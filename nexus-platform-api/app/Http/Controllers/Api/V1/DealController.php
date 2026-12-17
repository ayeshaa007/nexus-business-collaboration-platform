<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DealStatus;
use App\Http\Controllers\Api\V1\Concerns\RespondsWithPagination;
use App\Http\Controllers\Controller;
use App\Http\Requests\Deal\DealIndexRequest;
use App\Http\Requests\Deal\StoreDealRequest;
use App\Http\Requests\Deal\TransitionDealRequest;
use App\Http\Requests\Deal\UpdateDealRequest;
use App\Http\Resources\DealResource;
use App\Http\Responses\ApiResponse;
use App\Models\Deal;
use App\Models\User;
use App\Services\DealService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class DealController extends Controller
{
    use RespondsWithPagination;

    public function __construct(
        private readonly DealService $deals,
    ) {}

    public function index(DealIndexRequest $request): JsonResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $validated = $request->validated();

        $query = Deal::query()
            ->visibleTo($viewer)
            ->with([
                'escrow',
                'entrepreneur.entrepreneurProfile',
                'investor.investorProfile',
                'initiatedBy',
            ]);

        $statuses = $this->statusesFrom($validated['status'] ?? null);

        if ($statuses !== []) {
            $query->whereIn('status', $statuses);
        }

        $role = $validated['role'] ?? 'all';

        if ($role === 'entrepreneur') {
            $query->where('entrepreneur_id', $viewer->id);
        } elseif ($role === 'investor') {
            $query->where('investor_id', $viewer->id);
        }

        $search = trim((string) ($validated['search'] ?? ''));

        if ($search !== '') {
            $query->where(function (Builder $inner) use ($search): void {
                $like = '%'.$search.'%';

                $inner->where('title', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhereHas('entrepreneur', fn (Builder $user) => $user->where('name', 'like', $like))
                    ->orWhereHas('investor', fn (Builder $user) => $user->where('name', 'like', $like));
            });
        }

        if (! empty($validated['from'])) {
            $query->whereDate('created_at', '>=', $validated['from']);
        }

        if (! empty($validated['to'])) {
            $query->whereDate('created_at', '<=', $validated['to']);
        }

        $paginator = $query
            ->orderByDesc('last_activity_at')
            ->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 20));

        return ApiResponse::success(
            DealResource::collection($paginator->getCollection())->resolve(),
            'Deals retrieved.',
            200,
            ['pagination' => $this->paginationMeta($paginator)],
        );
    }

    public function store(StoreDealRequest $request): JsonResponse
    {
        Gate::authorize('create', Deal::class);

        /** @var User $actor */
        $actor = $request->user();
        $deal = $this->deals->create($actor, $request->validated());
        $this->loadDeal($deal);

        return ApiResponse::success(new DealResource($deal), 'Deal created.', 201);
    }

    public function show(Deal $deal): JsonResponse
    {
        Gate::authorize('view', $deal);
        $this->loadDeal($deal);

        return ApiResponse::success(new DealResource($deal), 'Deal retrieved.');
    }

    public function update(UpdateDealRequest $request, Deal $deal): JsonResponse
    {
        Gate::authorize('update', $deal);

        /** @var User $actor */
        $actor = $request->user();
        $deal = $this->deals->update($deal, $actor, $request->validated());
        $this->loadDeal($deal);

        return ApiResponse::success(new DealResource($deal), 'Deal updated.');
    }

    public function transition(TransitionDealRequest $request, Deal $deal): JsonResponse
    {
        Gate::authorize('transition', $deal);

        /** @var User $actor */
        $actor = $request->user();
        $deal = $this->deals->transition($deal, $actor, DealStatus::from($request->validated('status')));
        $this->loadDeal($deal);

        return ApiResponse::success(new DealResource($deal), 'Deal status updated.');
    }

    /**
     * @return array<int, string>
     */
    private function statusesFrom(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        $statuses = collect(explode(',', $value))
            ->map(fn (string $status): string => trim($status))
            ->filter(fn (string $status): bool => DealStatus::tryFrom($status) !== null)
            ->unique()
            ->values()
            ->all();

        return $statuses;
    }

    private function loadDeal(Deal $deal): void
    {
        $deal->load([
            'escrow',
            'entrepreneur.entrepreneurProfile',
            'investor.investorProfile',
            'initiatedBy',
        ]);
    }
}
