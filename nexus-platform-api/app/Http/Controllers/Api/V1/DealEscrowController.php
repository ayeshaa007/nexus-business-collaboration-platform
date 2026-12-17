<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\EscrowStatus;
use App\Http\Controllers\Api\V1\Concerns\RespondsWithPagination;
use App\Http\Controllers\Controller;
use App\Http\Requests\Escrow\CancelEscrowRequest;
use App\Http\Requests\Escrow\EscrowIdempotencyRequest;
use App\Http\Requests\Escrow\EscrowIndexRequest;
use App\Http\Requests\Escrow\StoreEscrowRequest;
use App\Http\Resources\DealEscrowResource;
use App\Http\Resources\EscrowActivityResource;
use App\Http\Responses\ApiResponse;
use App\Models\Deal;
use App\Models\DealEscrow;
use App\Models\User;
use App\Services\EscrowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DealEscrowController extends Controller
{
    use RespondsWithPagination;

    public function __construct(
        private readonly EscrowService $escrows,
    ) {}

    public function index(EscrowIndexRequest $request): JsonResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $validated = $request->validated();

        $query = DealEscrow::query()
            ->visibleTo($viewer)
            ->with(['deal.entrepreneur', 'deal.investor', 'initiatedBy', 'funder', 'beneficiary'])
            ->withCount('activities')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $statuses = $this->statusesFrom($validated['status'] ?? null);

        if ($statuses !== []) {
            $query->whereIn('status', $statuses);
        }

        if (! empty($validated['dealId'])) {
            $dealId = Deal::query()->where('public_id', $validated['dealId'])->value('id');

            if ($dealId !== null) {
                $query->where('deal_id', $dealId);
            }
        }

        $paginator = $query->paginate((int) ($validated['per_page'] ?? 20));

        return ApiResponse::success(
            DealEscrowResource::collection($paginator->getCollection())->resolve(),
            'Simulated escrows retrieved.',
            200,
            ['pagination' => $this->paginationMeta($paginator)],
        );
    }

    public function store(StoreEscrowRequest $request, Deal $deal): JsonResponse
    {
        Gate::authorize('create', [DealEscrow::class, $deal]);

        /** @var User $actor */
        $actor = $request->user();
        $escrow = $this->escrows->create($actor, $deal, $request->validated());

        return ApiResponse::success(
            new DealEscrowResource($escrow),
            'Simulated escrow created. It has not been funded yet.',
            201,
        );
    }

    public function show(DealEscrow $escrow): JsonResponse
    {
        Gate::authorize('view', $escrow);

        return ApiResponse::success(
            new DealEscrowResource($this->escrows->load($escrow)),
            'Simulated escrow retrieved.',
        );
    }

    public function fund(EscrowIdempotencyRequest $request, DealEscrow $escrow): JsonResponse
    {
        Gate::authorize('fund', $escrow);

        $escrow = $this->escrows->fund($escrow, $request->user(), $request->validated('idempotencyKey'));

        return ApiResponse::success(
            new DealEscrowResource($escrow),
            'Simulated escrow funded. No real money moved.',
        );
    }

    public function requestRelease(Request $request, DealEscrow $escrow): JsonResponse
    {
        Gate::authorize('requestRelease', $escrow);

        $escrow = $this->escrows->requestRelease($escrow, $request->user());

        return ApiResponse::success(
            new DealEscrowResource($escrow),
            'Simulated escrow release requested.',
        );
    }

    public function release(EscrowIdempotencyRequest $request, DealEscrow $escrow): JsonResponse
    {
        Gate::authorize('release', $escrow);

        $escrow = $this->escrows->release($escrow, $request->user(), $request->validated('idempotencyKey'));

        return ApiResponse::success(
            new DealEscrowResource($escrow),
            'Simulated escrow released. No real money moved.',
        );
    }

    public function refund(EscrowIdempotencyRequest $request, DealEscrow $escrow): JsonResponse
    {
        Gate::authorize('refund', $escrow);

        $escrow = $this->escrows->refund($escrow, $request->user(), $request->validated('idempotencyKey'));

        return ApiResponse::success(
            new DealEscrowResource($escrow),
            'Simulated escrow refunded. No real money moved.',
        );
    }

    public function cancel(CancelEscrowRequest $request, DealEscrow $escrow): JsonResponse
    {
        Gate::authorize('cancel', $escrow);

        $escrow = $this->escrows->cancel($escrow, $request->user(), $request->validated('reason'));

        return ApiResponse::success(
            new DealEscrowResource($escrow),
            'Simulated escrow cancelled.',
        );
    }

    public function activity(Request $request, DealEscrow $escrow): JsonResponse
    {
        Gate::authorize('viewActivity', $escrow);

        $validated = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $paginator = $escrow->activities()
            ->with('actor')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 20));

        return ApiResponse::success(
            EscrowActivityResource::collection($paginator->getCollection())->resolve(),
            'Simulated escrow activity retrieved.',
            200,
            ['pagination' => $this->paginationMeta($paginator)],
        );
    }

    /**
     * @return array<int, string>
     */
    private function statusesFrom(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        return collect(explode(',', $value))
            ->map(fn (string $status): string => trim($status))
            ->filter(fn (string $status): bool => EscrowStatus::tryFrom($status) !== null)
            ->unique()
            ->values()
            ->all();
    }
}
