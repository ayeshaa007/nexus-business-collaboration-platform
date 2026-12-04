<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DocumentActivityAction;
use App\Http\Controllers\Api\V1\Concerns\RespondsWithPagination;
use App\Http\Controllers\Controller;
use App\Http\Requests\Document\StoreDocumentShareRequest;
use App\Http\Resources\DocumentShareResource;
use App\Http\Responses\ApiResponse;
use App\Models\Document;
use App\Models\DocumentShare;
use App\Models\User;
use App\Services\DocumentActivityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DocumentShareController extends Controller
{
    use RespondsWithPagination;

    public function __construct(
        private readonly DocumentActivityService $activity,
    ) {}

    public function index(Request $request, Document $document): JsonResponse
    {
        Gate::authorize('share', $document);

        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $paginator = $document->shares()
            ->with([
                'sharedWith.entrepreneurProfile',
                'sharedWith.investorProfile',
                'sharedBy',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 20));

        return ApiResponse::success(
            DocumentShareResource::collection($paginator->getCollection())->resolve(),
            'Document shares retrieved.',
            200,
            ['pagination' => $this->paginationMeta($paginator)],
        );
    }

    public function store(StoreDocumentShareRequest $request, Document $document): JsonResponse
    {
        Gate::authorize('share', $document);

        /** @var User $owner */
        $owner = $request->user();
        $validated = $request->validated();

        $share = DB::transaction(function () use ($document, $owner, $validated): DocumentShare {
            /** @var User $recipient */
            $recipient = User::query()
                ->where('public_id', $validated['recipientId'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($recipient->is($owner)) {
                throw ValidationException::withMessages([
                    'recipientId' => 'You cannot share a document with yourself.',
                ]);
            }

            if ($recipient->isAdmin()) {
                throw ValidationException::withMessages([
                    'recipientId' => 'Documents cannot be shared with administrator accounts.',
                ]);
            }

            $existing = $document->shares()
                ->where('shared_with_user_id', $recipient->id)
                ->lockForUpdate()
                ->first();

            if ($existing !== null && $existing->isActive()) {
                throw ValidationException::withMessages([
                    'recipientId' => 'This document is already shared with this user.',
                ]);
            }

            $payload = [
                'shared_with_user_id' => $recipient->id,
                'shared_by_user_id' => $owner->id,
                'permission' => $validated['permission'],
                'expires_at' => $validated['expiresAt'] ?? null,
                'revoked_at' => null,
            ];

            if ($existing !== null) {
                $existing->update($payload);
                $share = $existing;
            } else {
                $share = $document->shares()->create($payload);
            }

            $this->activity->log($document, $owner, DocumentActivityAction::Shared, [
                'shareId' => $share->public_id,
                'recipientId' => $recipient->public_id,
                'permission' => $validated['permission'],
                'expiresAt' => $share->expires_at?->toIso8601String(),
            ]);

            return $share;
        });

        $share->load([
            'sharedWith.entrepreneurProfile',
            'sharedWith.investorProfile',
            'sharedBy',
        ]);

        return ApiResponse::success(
            new DocumentShareResource($share),
            'Document shared.',
            $share->wasRecentlyCreated ? 201 : 200,
        );
    }

    public function destroy(Request $request, Document $document, DocumentShare $share): JsonResponse
    {
        if ($share->document_id !== $document->id) {
            abort(404);
        }

        Gate::authorize('revokeShare', $document);

        /** @var User $owner */
        $owner = $request->user();

        if ($share->revoked_at === null) {
            $share->forceFill(['revoked_at' => now()])->save();

            $share->loadMissing('sharedWith');

            $this->activity->log($document, $owner, DocumentActivityAction::ShareRevoked, [
                'shareId' => $share->public_id,
                'recipientId' => $share->sharedWith?->public_id,
            ]);
        }

        $share->load([
            'sharedWith.entrepreneurProfile',
            'sharedWith.investorProfile',
            'sharedBy',
        ]);

        return ApiResponse::success(new DocumentShareResource($share), 'Document share revoked.');
    }
}
