<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Controllers\Api\V1\Concerns\RespondsWithPagination;
use App\Http\Controllers\Controller;
use App\Http\Requests\Directory\DiscoverUsersRequest;
use App\Http\Resources\UserResource;
use App\Http\Responses\ApiResponse;
use App\Models\EntrepreneurProfile;
use App\Models\InvestorProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class UserController extends Controller
{
    use RespondsWithPagination;

    public function index(DiscoverUsersRequest $request): JsonResponse
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $filters = $request->validated();
        $role = $this->resolveDiscoveryRole($viewer, $filters['role'] ?? null);

        $query = User::query()
            ->whereIn('role', UserRole::publiclyAssignable())
            ->whereKeyNot($viewer->getKey())
            ->with(['entrepreneurProfile', 'investorProfile']);

        if ($role !== null) {
            $query->where('role', $role);
        }

        $this->applyFilters($query, $filters, $role);

        $sort = $filters['sort'] ?? 'name';
        $direction = $filters['direction'] ?? 'asc';
        $perPage = (int) ($filters['per_page'] ?? 20);

        $paginator = $query
            ->orderBy($sort, $direction)
            ->orderBy('id')
            ->paginate($perPage);

        return ApiResponse::success(
            UserResource::collection($paginator->getCollection())->resolve(),
            'Users retrieved.',
            200,
            [
                'pagination' => $this->paginationMeta($paginator),
                'filters' => $this->filterOptions(),
            ],
        );
    }

    public function show(User $user): JsonResponse
    {
        Gate::authorize('view', $user);

        return ApiResponse::success(new UserResource($user->loadProfile()));
    }

    private function resolveDiscoveryRole(User $viewer, ?string $requestedRole): ?UserRole
    {
        if ($requestedRole !== null) {
            $role = UserRole::from($requestedRole);

            if (! $viewer->isAdmin() && $viewer->role === $role) {
                abort(403, 'You cannot discover users with your own role.');
            }

            return $role;
        }

        return match ($viewer->role) {
            UserRole::Entrepreneur => UserRole::Investor,
            UserRole::Investor => UserRole::Entrepreneur,
            UserRole::Admin => null,
        };
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters, ?UserRole $role): void
    {
        $search = trim((string) ($filters['search'] ?? ''));

        if ($search !== '') {
            $like = '%'.$search.'%';

            $query->where(function (Builder $inner) use ($like): void {
                $inner->where('name', 'like', $like)
                    ->orWhere('bio', 'like', $like)
                    ->orWhereHas('entrepreneurProfile', function (Builder $profile) use ($like): void {
                        $profile->where('startup_name', 'like', $like)
                            ->orWhere('pitch_summary', 'like', $like)
                            ->orWhere('industry', 'like', $like)
                            ->orWhere('location', 'like', $like);
                    })
                    ->orWhereHas('investorProfile', function (Builder $profile) use ($like): void {
                        $profile->where('location', 'like', $like)
                            ->orWhere('investment_interests', 'like', $like)
                            ->orWhere('investment_stage', 'like', $like);
                    });
            });
        }

        $location = trim((string) ($filters['location'] ?? ''));
        if ($location !== '') {
            $like = '%'.$location.'%';

            $query->where(function (Builder $inner) use ($like): void {
                $inner->whereHas('entrepreneurProfile', fn (Builder $profile) => $profile->where('location', 'like', $like))
                    ->orWhereHas('investorProfile', fn (Builder $profile) => $profile->where('location', 'like', $like));
            });
        }

        $industries = $this->parseList($filters['industry'] ?? null);
        if ($industries !== []) {
            $query->where(function (Builder $inner) use ($industries, $role): void {
                if ($role !== UserRole::Investor) {
                    $inner->whereHas('entrepreneurProfile', function (Builder $profile) use ($industries): void {
                        $profile->where(function (Builder $valuesQuery) use ($industries): void {
                            foreach ($industries as $industry) {
                                $valuesQuery->orWhere('industry', 'like', '%'.$industry.'%');
                            }
                        });
                    });
                }

                if ($role !== UserRole::Entrepreneur) {
                    $method = $role === UserRole::Investor ? 'whereHas' : 'orWhereHas';
                    $inner->{$method}('investorProfile', function (Builder $profile) use ($industries): void {
                        $profile->where(function (Builder $valuesQuery) use ($industries): void {
                            foreach ($industries as $industry) {
                                $valuesQuery->orWhere('investment_interests', 'like', '%'.$industry.'%');
                            }
                        });
                    });
                }
            });
        }

        $this->applyProfileListFilter($query, 'stage', 'investorProfile', 'investment_stage', $filters);
        $this->applyProfileListFilter($query, 'interest', 'investorProfile', 'investment_interests', $filters);

        $fundingRanges = $this->parseList($filters['fundingRange'] ?? null);
        if ($fundingRanges !== []) {
            $this->applyFundingRanges($query, $fundingRanges);
        }
    }

    /**
     * @return array<int, string>
     */
    private function parseList(mixed $value): array
    {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $raw))));
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyProfileListFilter(
        Builder $query,
        string $filterKey,
        string $relation,
        string $column,
        array $filters,
    ): void {
        $raw = trim((string) ($filters[$filterKey] ?? ''));
        if ($raw === '') {
            return;
        }

        $values = array_values(array_filter(array_map('trim', explode(',', $raw))));
        if ($values === []) {
            return;
        }

        $query->whereHas($relation, function (Builder $profile) use ($values, $column): void {
            $profile->where(function (Builder $valuesQuery) use ($values, $column): void {
                foreach ($values as $value) {
                    $valuesQuery->orWhere($column, 'like', '%'.$value.'%');
                }
            });
        });
    }

    /**
     * @param  array<int, string>  $ranges
     */
    private function applyFundingRanges(Builder $query, array $ranges): void
    {
        $amount = "(CASE
            WHEN funding_needed LIKE '%K' THEN CAST(REPLACE(REPLACE(funding_needed, '$', ''), 'K', '') AS DECIMAL(14,2)) * 1000
            WHEN funding_needed LIKE '%M' THEN CAST(REPLACE(REPLACE(funding_needed, '$', ''), 'M', '') AS DECIMAL(14,2)) * 1000000
            ELSE CAST(REPLACE(funding_needed, '$', '') AS DECIMAL(14,2))
        END)";

        $query->whereHas('entrepreneurProfile', function (Builder $profile) use ($ranges, $amount): void {
            $profile->where(function (Builder $rangeQuery) use ($ranges, $amount): void {
                foreach ($ranges as $range) {
                    $condition = match ($range) {
                        'under_500k' => "{$amount} < 500000",
                        '500k_1m' => "{$amount} >= 500000 AND {$amount} <= 1000000",
                        '1m_5m' => "{$amount} > 1000000 AND {$amount} <= 5000000",
                        'over_5m' => "{$amount} > 5000000",
                        default => null,
                    };

                    if ($condition !== null) {
                        $rangeQuery->orWhereRaw($condition);
                    }
                }
            });
        });
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function filterOptions(): array
    {
        $industries = EntrepreneurProfile::query()
            ->whereNotNull('industry')
            ->where('industry', '!=', '')
            ->distinct()
            ->orderBy('industry')
            ->pluck('industry')
            ->all();

        $locations = EntrepreneurProfile::query()
            ->whereNotNull('location')
            ->pluck('location')
            ->merge(InvestorProfile::query()->whereNotNull('location')->pluck('location'))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        $stages = InvestorProfile::query()
            ->whereNotNull('investment_stage')
            ->get()
            ->pluck('investment_stage')
            ->flatten()
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        $interests = InvestorProfile::query()
            ->whereNotNull('investment_interests')
            ->get()
            ->pluck('investment_interests')
            ->flatten()
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        return [
            'industries' => $industries,
            'locations' => $locations,
            'stages' => $stages,
            'interests' => $interests,
        ];
    }
}
