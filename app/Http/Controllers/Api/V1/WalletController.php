<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\WalletCurrency;
use App\Enums\WalletTransactionType;
use App\Http\Controllers\Api\V1\Concerns\RespondsWithPagination;
use App\Http\Controllers\Controller;
use App\Http\Requests\Wallet\DepositRequest;
use App\Http\Requests\Wallet\WalletTransactionIndexRequest;
use App\Http\Requests\Wallet\WithdrawRequest;
use App\Http\Resources\WalletResource;
use App\Http\Resources\WalletTransactionResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class WalletController extends Controller
{
    use RespondsWithPagination;

    public function __construct(
        private readonly WalletService $wallets,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'currency' => ['sometimes', 'string', Rule::enum(WalletCurrency::class)],
        ]);

        /** @var User $user */
        $user = $request->user();
        $currency = WalletCurrency::from($validated['currency'] ?? 'USD');
        $wallet = $this->wallets->walletFor($user, $currency);

        Gate::authorize('view', $wallet);

        $data = (new WalletResource($wallet))->resolve();
        $data['availableCurrencies'] = $user->wallets()
            ->orderBy('currency')
            ->pluck('currency')
            ->values()
            ->all();

        return ApiResponse::success($data, 'Simulated wallet retrieved.');
    }

    public function transactions(WalletTransactionIndexRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $currency = WalletCurrency::from($validated['currency'] ?? 'USD');
        $wallet = $this->wallets->walletFor($user, $currency);

        Gate::authorize('view', $wallet);

        $query = WalletTransaction::query()
            ->where('wallet_id', $wallet->id)
            ->with(['deal', 'escrow'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (! empty($validated['type'])) {
            $query->where('type', WalletTransactionType::from($validated['type'])->value);
        }

        if (! empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        if (! empty($validated['from'])) {
            $query->whereDate('created_at', '>=', $validated['from']);
        }

        if (! empty($validated['to'])) {
            $query->whereDate('created_at', '<=', $validated['to']);
        }

        $paginator = $query->paginate((int) ($validated['per_page'] ?? 20));

        return ApiResponse::success(
            WalletTransactionResource::collection($paginator->getCollection())->resolve(),
            'Simulated wallet transactions retrieved.',
            200,
            ['pagination' => $this->paginationMeta($paginator)],
        );
    }

    public function deposit(DepositRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $wallet = $this->wallets->walletFor($user, WalletCurrency::from($validated['currency']));
        Gate::authorize('deposit', $wallet);

        $transaction = $this->wallets->deposit(
            user: $user,
            currency: WalletCurrency::from($validated['currency']),
            amountMinor: $this->minorUnits($validated['amount']),
            idempotencyKey: $validated['idempotencyKey'],
            note: $validated['note'] ?? null,
        );

        return $this->transactionResponse($transaction, 'Simulated deposit recorded. No real money moved.');
    }

    public function withdraw(WithdrawRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $wallet = $this->wallets->walletFor($user, WalletCurrency::from($validated['currency']));
        Gate::authorize('withdraw', $wallet);

        $transaction = $this->wallets->withdraw(
            user: $user,
            currency: WalletCurrency::from($validated['currency']),
            amountMinor: $this->minorUnits($validated['amount']),
            idempotencyKey: $validated['idempotencyKey'],
            note: $validated['note'] ?? null,
        );

        return $this->transactionResponse($transaction, 'Simulated withdrawal recorded. No real money moved.');
    }

    private function transactionResponse(WalletTransaction $transaction, string $message): JsonResponse
    {
        $transaction->loadMissing('wallet');

        return ApiResponse::success(
            [
                'transaction' => (new WalletTransactionResource($transaction))->resolve(),
                'wallet' => (new WalletResource($transaction->wallet))->resolve(),
            ],
            $message,
            201,
        );
    }

    private function minorUnits(string $amount): int
    {
        return Money::toMinorUnits($amount);
    }
}
