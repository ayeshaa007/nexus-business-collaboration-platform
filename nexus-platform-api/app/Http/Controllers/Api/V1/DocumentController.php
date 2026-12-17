<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DocumentActivityAction;
use App\Http\Controllers\Api\V1\Concerns\RespondsWithPagination;
use App\Http\Controllers\Controller;
use App\Http\Requests\Document\DocumentIndexRequest;
use App\Http\Requests\Document\StoreDocumentRequest;
use App\Http\Resources\DocumentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Document;
use App\Models\User;
use App\Services\DocumentActivityService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class DocumentController extends Controller
{
    use RespondsWithPagination;

    public function __construct(
        private readonly DocumentActivityService $activity,
    ) {}

    public function index(DocumentIndexRequest $request): JsonResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $filters = $request->validated();

        $query = Document::query()
            ->with([
                'owner.entrepreneurProfile',
                'owner.investorProfile',
                'shares' => fn ($share) => $share
                    ->where('shared_with_user_id', $viewer->id)
                    ->active(),
            ])
            ->withCount([
                'shares as active_shares_count' => fn ($share) => $share->active(),
            ]);

        $scope = $filters['scope'] ?? 'all';

        if ($scope === 'owned') {
            $query->ownedBy($viewer);
        } elseif ($scope === 'shared') {
            $query->sharedWith($viewer);
        } else {
            $query->visibleTo($viewer);
        }

        if (isset($filters['category'])) {
            $query->where('category', $filters['category']);
        }

        if (isset($filters['owner'])) {
            /** @var User $owner */
            $owner = User::query()->where('public_id', $filters['owner'])->firstOrFail();
            $query->where('owner_id', $owner->id);
        }

        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $like = '%'.$search.'%';

            $query->where(function (Builder $inner) use ($like): void {
                $inner->where('original_name', 'like', $like)
                    ->orWhere('description', 'like', $like);
            });
        }

        $paginator = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20));

        return ApiResponse::success(
            DocumentResource::collection($paginator->getCollection())->resolve(),
            'Documents retrieved.',
            200,
            ['pagination' => $this->paginationMeta($paginator)],
        );
    }

    public function store(StoreDocumentRequest $request): JsonResponse
    {
        /** @var User $owner */
        $owner = $request->user();
        $validated = $request->validated();

        /** @var UploadedFile $file */
        $file = $request->file('file');
        $incomingBytes = (int) $file->getSize();

        // Reject obviously over-quota uploads before writing the file. The
        // transaction below repeats the check while holding a user-row lock so
        // parallel uploads cannot both slip past the quota.
        $this->assertWithinQuota($owner, $incomingBytes);

        $disk = 'local';
        $extension = strtolower($file->getClientOriginalExtension());
        $directory = 'documents/'.$owner->public_id;
        $storedName = (string) Str::ulid().'.'.$extension;
        $storedPath = $file->storeAs($directory, $storedName, $disk);

        if ($storedPath === false) {
            throw new RuntimeException('Unable to store the uploaded document.');
        }

        try {
            $document = DB::transaction(function () use ($owner, $file, $validated, $storedPath, $disk, $extension, $incomingBytes): Document {
                User::query()->whereKey($owner->id)->lockForUpdate()->first();

                $this->assertWithinQuota($owner, $incomingBytes);

                $document = Document::create([
                    'owner_id' => $owner->id,
                    'original_name' => $this->safeOriginalName($file->getClientOriginalName(), $extension),
                    'stored_path' => $storedPath,
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'extension' => $extension,
                    'size' => $file->getSize(),
                    'category' => $validated['category'],
                    'description' => $validated['description'] ?? null,
                    'disk' => $disk,
                ]);

                $this->activity->log($document, $owner, DocumentActivityAction::Uploaded);

                return $document;
            });
        } catch (Throwable $exception) {
            // Do not leave an orphaned confidential file behind.
            Storage::disk($disk)->delete($storedPath);

            throw $exception;
        }

        $document->load($this->detailRelations($owner));

        return ApiResponse::success(
            new DocumentResource($document),
            'Document uploaded.',
            201,
        );
    }

    public function show(Request $request, Document $document): JsonResponse
    {
        Gate::authorize('view', $document);

        /** @var User $viewer */
        $viewer = $request->user();

        $this->activity->log($document, $viewer, DocumentActivityAction::Viewed);

        $document->load($this->detailRelations($viewer));
        $document->loadCount([
            'shares as active_shares_count' => fn ($share) => $share->active(),
        ]);

        return ApiResponse::success(new DocumentResource($document));
    }

    public function download(Request $request, Document $document): StreamedResponse
    {
        Gate::authorize('download', $document);

        /** @var User $viewer */
        $viewer = $request->user();

        $disk = Storage::disk($document->disk);

        if (! $disk->exists($document->stored_path)) {
            abort(404, 'The document file is no longer available.');
        }

        $this->activity->log($document, $viewer, DocumentActivityAction::Downloaded);

        return $disk->download($document->stored_path, $document->original_name, [
            'Content-Type' => $document->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, Document $document): JsonResponse
    {
        Gate::authorize('delete', $document);

        /** @var User $viewer */
        $viewer = $request->user();

        DB::transaction(function () use ($document, $viewer): void {
            $this->activity->log($document, $viewer, DocumentActivityAction::Deleted);

            // Soft delete keeps the audit trail while hiding the document from
            // every endpoint, including existing shares.
            $document->delete();
        });

        return ApiResponse::success(null, 'Document deleted.');
    }

    /**
     * @return array<int|string, mixed>
     */
    private function detailRelations(User $viewer): array
    {
        return [
            'owner.entrepreneurProfile',
            'owner.investorProfile',
            'shares' => fn ($share) => $share
                ->where('shared_with_user_id', $viewer->id)
                ->active(),
        ];
    }

    private function assertWithinQuota(User $owner, int $incomingBytes): void
    {
        $usage = Document::withTrashed()
            ->where('owner_id', $owner->id)
            ->selectRaw('COUNT(*) as total, COALESCE(SUM(size), 0) as bytes')
            ->first();

        $maxFiles = max(1, (int) config('documents.max_per_user', 100));
        $maxBytes = max(1, (int) config('documents.max_storage_bytes_per_user', 268435456));

        if ((int) ($usage->total ?? 0) >= $maxFiles) {
            throw ValidationException::withMessages([
                'file' => "You have reached the maximum of {$maxFiles} stored documents.",
            ]);
        }

        if ((int) ($usage->bytes ?? 0) + $incomingBytes > $maxBytes) {
            throw ValidationException::withMessages([
                'file' => 'This upload would exceed your storage quota.',
            ]);
        }
    }

    private function safeOriginalName(string $name, string $extension): string
    {
        // Strip directory components and control characters before using the
        // name in a Content-Disposition header.
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = trim($name);

        if ($name === '') {
            return 'document.'.$extension;
        }

        return Str::substr($name, 0, 200);
    }
}
