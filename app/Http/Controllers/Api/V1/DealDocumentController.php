<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\RespondsWithPagination;
use App\Http\Controllers\Controller;
use App\Http\Requests\Deal\LinkDealDocumentRequest;
use App\Http\Resources\DocumentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Deal;
use App\Models\Document;
use App\Models\User;
use App\Services\DealDocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DealDocumentController extends Controller
{
    use RespondsWithPagination;

    public function __construct(
        private readonly DealDocumentService $documents,
    ) {}

    public function index(Request $request, Deal $deal): JsonResponse
    {
        Gate::authorize('viewDocuments', $deal);

        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        /** @var User $viewer */
        $viewer = $request->user();

        // Only documents the viewer is already authorized to see are exposed,
        // even when the counterparty linked them to the deal.
        $paginator = $deal->documents()
            ->visibleTo($viewer)
            ->with('owner')
            ->orderByDesc('deal_documents.created_at')
            ->orderByDesc('deal_documents.id')
            ->paginate((int) ($validated['per_page'] ?? 20));

        return ApiResponse::success(
            DocumentResource::collection($paginator->getCollection())->resolve(),
            'Deal documents retrieved.',
            200,
            ['pagination' => $this->paginationMeta($paginator)],
        );
    }

    public function store(LinkDealDocumentRequest $request, Deal $deal): JsonResponse
    {
        Gate::authorize('linkDocument', $deal);

        $document = Document::query()
            ->where('public_id', $request->validated('documentId'))
            ->firstOrFail();

        // Reuse Phase 5 document authorization; linking never bypasses it.
        Gate::authorize('view', $document);

        /** @var User $actor */
        $actor = $request->user();

        [$document, $created] = $this->documents->link($deal, $document, $actor);
        $document->load('owner');

        return ApiResponse::success(
            new DocumentResource($document),
            $created ? 'Document linked to deal.' : 'Document is already linked to this deal.',
            $created ? 201 : 200,
        );
    }

    public function destroy(Request $request, Deal $deal, Document $document): JsonResponse
    {
        Gate::authorize('unlinkDocument', $deal);
        Gate::authorize('view', $document);

        /** @var User $actor */
        $actor = $request->user();

        $this->documents->unlink($deal, $document, $actor);

        return ApiResponse::success(null, 'Document unlinked from deal.');
    }
}
