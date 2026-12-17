import React, { useCallback, useEffect, useMemo, useState } from 'react';
import {
  AlertCircle,
  ArrowDownLeft,
  ArrowUpRight,
  CheckCircle2,
  Loader2,
  Lock,
  Plus,
  RefreshCw,
  ShieldCheck,
  Wallet as WalletIcon,
} from 'lucide-react';
import { WalletCard } from '../../components/payments/WalletCard';
import { TransactionTable } from '../../components/payments/TransactionTable';
import { FundingDealFlow } from '../../components/payments/FundingDealFlow';
import { DepositWithdrawModal } from '../../components/payments/DepositWithdrawModal';
import { CreateEscrowModal } from '../../components/payments/CreateEscrowModal';
import { EscrowDetailsModal } from '../../components/payments/EscrowDetailsModal';
import { EscrowCard } from '../../components/payments/EscrowCard';
import { Card, CardBody, CardHeader } from '../../components/ui/Card';
import { Button } from '../../components/ui/Button';
import { Badge } from '../../components/ui/Badge';
import { useAuth } from '../../context/AuthContext';
import { paymentsApi } from '../../api/payments';
import {
  normalizeEscrow,
  normalizeWallet,
  normalizeWalletTransaction,
} from '../../utils/apiModels';
import {
  escrowFlowSteps,
  escrowStatusLabel,
  formatWalletDate,
  formatWalletMoney,
  isTransactionCredit,
  paymentErrorMessage,
  transactionTypeLabel,
  walletCurrencyOptions,
} from '../../utils/payments';

const emptyMeta = { currentPage: 1, perPage: 20, total: 0, lastPage: 1 };
const emptyFilters = { type: 'all', status: 'all', from: '', to: '', search: '' };

const escrowFilters = [
  { value: 'all', label: 'All escrows' },
  { value: 'pending', label: 'Pending' },
  { value: 'funded', label: 'Funded' },
  { value: 'release_requested', label: 'Release requested' },
  { value: 'released', label: 'Released' },
  { value: 'refunded', label: 'Refunded' },
  { value: 'cancelled', label: 'Cancelled' },
];

const typeIcon = {
  deposit: <ArrowDownLeft size={15} className="text-green-600" />,
  withdrawal: <ArrowUpRight size={15} className="text-red-500" />,
  escrow_reserve: <Lock size={15} className="text-yellow-600" />,
  escrow_release: <ArrowDownLeft size={15} className="text-primary-600" />,
  escrow_refund: <RefreshCw size={15} className="text-secondary-600" />,
};

export const PaymentsPage = () => {
  const { user } = useAuth();
  const isAdmin = user?.role === 'admin';

  const [currency, setCurrency] = useState('USD');
  const [wallet, setWallet] = useState(null);
  const [walletLoading, setWalletLoading] = useState(!isAdmin);

  const [transactions, setTransactions] = useState([]);
  const [txMeta, setTxMeta] = useState(emptyMeta);
  const [txPage, setTxPage] = useState(1);
  const [filters, setFilters] = useState(emptyFilters);
  const [txLoading, setTxLoading] = useState(!isAdmin);

  const [escrows, setEscrows] = useState([]);
  const [escrowMeta, setEscrowMeta] = useState(emptyMeta);
  const [escrowStatus, setEscrowStatus] = useState('all');
  const [escrowsLoading, setEscrowsLoading] = useState(!isAdmin);

  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');
  const [walletRefresh, setWalletRefresh] = useState(0);
  const [escrowRefresh, setEscrowRefresh] = useState(0);
  const [txRefresh, setTxRefresh] = useState(0);

  const [moneyModal, setMoneyModal] = useState(null);
  const [createEscrowOpen, setCreateEscrowOpen] = useState(false);
  const [selectedEscrowId, setSelectedEscrowId] = useState(null);

  const loadWallet = useCallback(async () => {
    if (isAdmin) return;

    setWalletLoading(true);
    setError('');

    try {
      const data = await paymentsApi.wallet({ currency });
      setWallet(normalizeWallet(data));
    } catch (loadError) {
      setWallet(null);
      setError(paymentErrorMessage(loadError));
    } finally {
      setWalletLoading(false);
    }
  }, [currency, isAdmin]);

  const loadTransactions = useCallback(async () => {
    if (isAdmin) return;

    setTxLoading(true);

    try {
      const response = await paymentsApi.transactions({
        currency,
        type: filters.type !== 'all' ? filters.type : undefined,
        status: filters.status !== 'all' ? filters.status : undefined,
        from: filters.from || undefined,
        to: filters.to || undefined,
        page: txPage,
        per_page: 20,
      });

      setTransactions(
        (response.data || []).map(normalizeWalletTransaction).filter(Boolean),
      );
      setTxMeta(response.meta?.pagination || emptyMeta);
    } catch (loadError) {
      setTransactions([]);
      setTxMeta(emptyMeta);
      setError((current) => current || paymentErrorMessage(loadError));
    } finally {
      setTxLoading(false);
    }
  }, [currency, filters.type, filters.status, filters.from, filters.to, txPage, isAdmin]);

  const loadEscrows = useCallback(async () => {
    if (isAdmin) return;

    setEscrowsLoading(true);

    try {
      const response = await paymentsApi.escrows({
        status: escrowStatus !== 'all' ? escrowStatus : undefined,
        per_page: 50,
      });

      setEscrows((response.data || []).map(normalizeEscrow).filter(Boolean));
      setEscrowMeta(response.meta?.pagination || emptyMeta);
    } catch (loadError) {
      setEscrows([]);
      setEscrowMeta(emptyMeta);
      setError((current) => current || paymentErrorMessage(loadError));
    } finally {
      setEscrowsLoading(false);
    }
  }, [escrowStatus, isAdmin]);

  useEffect(() => {
    loadWallet();
  }, [loadWallet, walletRefresh]);

  useEffect(() => {
    loadTransactions();
  }, [loadTransactions, txRefresh]);

  useEffect(() => {
    loadEscrows();
  }, [loadEscrows, escrowRefresh]);

  const handleCurrencyChange = (nextCurrency) => {
    setCurrency(nextCurrency);
    setTxPage(1);
  };

  const handleFilterChange = (nextFilters) => {
    const { search, ...serverFilters } = nextFilters;
    setFilters({ ...serverFilters, search: search ?? '' });
    setTxPage(1);
  };

  const handleMoneyCompleted = (response) => {
    setSuccess(
      response?.transaction?.type === 'withdrawal'
        ? 'Simulated withdrawal recorded. No real money moved.'
        : 'Simulated deposit recorded. No real money moved.',
    );
    setError('');

    if (response?.wallet) {
      setWallet(normalizeWallet(response.wallet));

      if (response.wallet.currency && response.wallet.currency !== currency) {
        setCurrency(response.wallet.currency);
      }
    }

    setWalletRefresh((value) => value + 1);
    setTxRefresh((value) => value + 1);
    setEscrowRefresh((value) => value + 1);
  };

  const handleEscrowCreated = (escrow) => {
    setCreateEscrowOpen(false);
    setSuccess('Simulated escrow created. It is not funded yet.');
    setError('');
    setEscrowRefresh((value) => value + 1);
    setSelectedEscrowId(escrow?.id || null);
  };

  const handleEscrowChanged = () => {
    setEscrowRefresh((value) => value + 1);
    setWalletRefresh((value) => value + 1);
    setTxRefresh((value) => value + 1);
  };

  const featuredEscrow = useMemo(
    () =>
      escrows.find((escrow) => escrow.id === selectedEscrowId) ||
      escrows[0] ||
      null,
    [escrows, selectedEscrowId],
  );

  const stats = [
    {
      label: 'Available',
      value: wallet ? formatWalletMoney(wallet.balance, wallet.currency) : '-',
      color: 'text-green-700',
      bg: 'bg-green-50',
    },
    {
      label: 'Reserved in escrow',
      value: wallet ? formatWalletMoney(wallet.reserved, wallet.currency) : '-',
      color: 'text-amber-700',
      bg: 'bg-amber-50',
    },
    {
      label: 'Simulated escrows',
      value: escrowMeta.total ?? escrows.length,
      color: 'text-primary-700',
      bg: 'bg-primary-50',
    },
    {
      label: 'Ledger entries',
      value: txMeta.total ?? transactions.length,
      color: 'text-secondary-700',
      bg: 'bg-secondary-50',
    },
  ];

  if (isAdmin) {
    return (
      <div className="animate-fade-in space-y-6">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Payments &amp; Wallet</h1>
          <p className="text-gray-600">
            Simulated wallet, ledger, and deal escrow for entrepreneurs and investors
          </p>
        </div>
        <div className="flex items-start gap-2 rounded-lg border border-gray-200 bg-gray-50 p-4 text-sm text-gray-600">
          <AlertCircle size={17} className="mt-0.5 flex-shrink-0" />
          <span>
            Administrator accounts cannot own wallets or participate in deal escrows, so no
            simulated financial data is shown. All wallet activity is simulated and for testing
            only.
          </span>
        </div>
      </div>
    );
  }

  return (
    <div className="animate-fade-in space-y-6">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Payments &amp; Wallet</h1>
          <p className="text-gray-600">
            Simulated deposits, withdrawals, ledger history, and deal escrow
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <span className="rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-700">
            SIMULATED / TEST ONLY
          </span>
          <Button
            size="sm"
            variant="outline"
            leftIcon={<Plus size={15} />}
            onClick={() => setCreateEscrowOpen(true)}
          >
            New escrow
          </Button>
        </div>
      </div>

      {success && (
        <div className="flex items-start gap-2 rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-700">
          <CheckCircle2 size={16} className="mt-0.5 flex-shrink-0" />
          <span>{success}</span>
        </div>
      )}

      {error && (
        <div className="flex flex-wrap items-start justify-between gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
          <span className="flex items-start gap-2">
            <AlertCircle size={16} className="mt-0.5 flex-shrink-0" />
            <span>{error}</span>
          </span>
          <Button
            size="xs"
            variant="outline"
            leftIcon={<RefreshCw size={12} />}
            onClick={() => {
              setError('');
              setWalletRefresh((value) => value + 1);
              setTxRefresh((value) => value + 1);
              setEscrowRefresh((value) => value + 1);
            }}
          >
            Retry
          </Button>
        </div>
      )}

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div className="space-y-5">
          <WalletCard
            wallet={wallet}
            currencies={wallet?.availableCurrencies || [currency]}
            onCurrencyChange={handleCurrencyChange}
            onDeposit={() => setMoneyModal('deposit')}
            onWithdraw={() => setMoneyModal('withdraw')}
            isLoading={walletLoading}
          />

          <div className="grid grid-cols-2 gap-3">
            {stats.map((stat) => (
              <Card key={stat.label} className={stat.bg}>
                <CardBody className="px-4 py-3">
                  <p className="text-xs text-gray-500">{stat.label}</p>
                  <p className={`truncate text-sm font-bold ${stat.color}`}>{stat.value}</p>
                </CardBody>
              </Card>
            ))}
          </div>

          <div className="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
            <ShieldCheck size={15} className="mt-0.5 flex-shrink-0" />
            <span>
              Every balance and transaction here is simulated test data. There is no payment
              gateway, bank connection, or custody of real funds.
            </span>
          </div>
        </div>

        <div className="space-y-5 lg:col-span-2">
          {featuredEscrow ? (
            <div className="space-y-2">
              <div className="flex items-center justify-between">
                <h2 className="text-sm font-semibold uppercase tracking-wide text-gray-500">
                  Featured escrow progress
                </h2>
                <Button
                  size="xs"
                  variant="link"
                  onClick={() => setSelectedEscrowId(featuredEscrow.id)}
                >
                  Open details
                </Button>
              </div>
              <FundingDealFlow
                steps={escrowFlowSteps(featuredEscrow)}
                dealName={featuredEscrow.deal?.title}
                totalAmount={formatWalletMoney(
                  featuredEscrow.amount,
                  featuredEscrow.currency,
                )}
                totalAmountLabel={
                  featuredEscrow.isPartial ? 'Partial escrow amount' : 'Escrow amount'
                }
                completionTitle={
                  featuredEscrow.status === 'refunded'
                    ? 'Escrow refunded'
                    : featuredEscrow.status === 'cancelled'
                      ? 'Escrow cancelled'
                      : 'Deal Complete!'
                }
                completionDetail={
                  featuredEscrow.status === 'refunded'
                    ? 'Reserved simulated funds were returned to the funder.'
                    : featuredEscrow.status === 'cancelled'
                      ? 'No simulated funds were reserved for this escrow.'
                      : 'Simulated funds were released to the beneficiary.'
                }
              />
            </div>
          ) : (
            <Card>
              <CardBody className="flex flex-col items-center gap-2 py-8 text-center">
                <span className="rounded-full bg-primary-50 p-3 text-primary-600">
                  <Lock size={20} />
                </span>
                <p className="text-sm font-semibold text-gray-900">No simulated escrow yet</p>
                <p className="max-w-md text-xs text-gray-500">
                  Escrows can only be created for accepted deals. Create one to track simulated
                  funding, release requests, and settlement.
                </p>
                <Button
                  size="sm"
                  leftIcon={<Plus size={14} />}
                  onClick={() => setCreateEscrowOpen(true)}
                >
                  New escrow
                </Button>
              </CardBody>
            </Card>
          )}

          <Card>
            <CardHeader>
              <div className="flex items-center justify-between">
                <h2 className="text-base font-semibold text-gray-900">Recent activity</h2>
                <Badge variant="warning" size="sm">
                  Simulated
                </Badge>
              </div>
            </CardHeader>
            <CardBody className="space-y-2 p-3">
              {txLoading ? (
                <div className="flex items-center justify-center gap-2 py-6 text-sm text-gray-500">
                  <Loader2 size={16} className="animate-spin" /> Loading ledger…
                </div>
              ) : transactions.length === 0 ? (
                <div className="flex flex-col items-center gap-1 py-6 text-center">
                  <WalletIcon size={22} className="text-gray-300" />
                  <p className="text-sm text-gray-500">No simulated activity yet.</p>
                  <p className="text-xs text-gray-400">
                    Record a test deposit to start the ledger.
                  </p>
                </div>
              ) : (
                transactions.slice(0, 4).map((transaction) => {
                  const credit = isTransactionCredit(transaction.type);

                  return (
                    <div
                      key={transaction.id}
                      className="flex items-center gap-3 rounded-lg p-2 transition-colors hover:bg-gray-50"
                    >
                      <div className="rounded-lg bg-gray-100 p-2">
                        {typeIcon[transaction.type] || (
                          <RefreshCw size={15} className="text-gray-500" />
                        )}
                      </div>
                      <div className="min-w-0 flex-1">
                        <p className="truncate text-sm font-medium text-gray-900">
                          {transaction.description || transactionTypeLabel(transaction.type)}
                        </p>
                        <p className="text-xs text-gray-500">
                          {formatWalletDate(transaction.createdAt)} ·{' '}
                          {transactionTypeLabel(transaction.type)}
                        </p>
                      </div>
                      <div className="text-right">
                        <p
                          className={`text-sm font-semibold ${
                            credit ? 'text-green-600' : 'text-red-600'
                          }`}
                        >
                          {credit ? '+' : '-'}
                          {formatWalletMoney(transaction.amount, transaction.currency)}
                        </p>
                        <Badge
                          variant={transaction.status === 'completed' ? 'success' : 'warning'}
                          size="sm"
                        >
                          {transaction.statusLabel || transaction.status}
                        </Badge>
                      </div>
                    </div>
                  );
                })
              )}
            </CardBody>
          </Card>
        </div>
      </div>

      <Card>
        <CardHeader>
          <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
              <h2 className="text-lg font-semibold text-gray-900">Deal escrows</h2>
              <p className="text-xs text-gray-500">
                Reserved simulated funds are tracked per accepted deal. Participation in a deal
                does not grant wallet or document permissions.
              </p>
            </div>
            <div className="flex items-center gap-2">
              <select
                className="rounded-lg border border-gray-300 px-2 py-1.5 text-sm focus:border-primary-500 focus:outline-none"
                value={escrowStatus}
                onChange={(event) => setEscrowStatus(event.target.value)}
                aria-label="Filter escrows by status"
              >
                {escrowFilters.map((filter) => (
                  <option key={filter.value} value={filter.value}>
                    {filter.label}
                  </option>
                ))}
              </select>
              <Button
                size="sm"
                leftIcon={<Plus size={14} />}
                onClick={() => setCreateEscrowOpen(true)}
              >
                New escrow
              </Button>
            </div>
          </div>
        </CardHeader>
        <CardBody>
          {escrowsLoading ? (
            <div className="flex items-center justify-center gap-2 py-10 text-sm text-gray-500">
              <Loader2 size={17} className="animate-spin" /> Loading simulated escrows…
            </div>
          ) : escrows.length === 0 ? (
            <div className="py-8 text-center">
              <p className="text-sm font-medium text-gray-700">
                {escrowStatus === 'all'
                  ? 'No simulated escrows yet.'
                  : `No escrows with status “${escrowStatusLabel(escrowStatus)}”.`}
              </p>
              <p className="mt-1 text-xs text-gray-500">
                Escrow creation requires an accepted deal between an entrepreneur and an
                investor.
              </p>
            </div>
          ) : (
            <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
              {escrows.map((escrow) => (
                <EscrowCard
                  key={escrow.id}
                  escrow={escrow}
                  onOpen={(item) => setSelectedEscrowId(item.id)}
                />
              ))}
            </div>
          )}
        </CardBody>
      </Card>

      <TransactionTable
        transactions={transactions}
        meta={txMeta}
        page={txPage}
        onPageChange={setTxPage}
        isLoading={txLoading}
        filters={filters}
        onFilterChange={handleFilterChange}
      />

      {moneyModal && (
        <DepositWithdrawModal
          mode={moneyModal}
          wallet={wallet}
          onClose={() => setMoneyModal(null)}
          onCompleted={handleMoneyCompleted}
        />
      )}

      {createEscrowOpen && (
        <CreateEscrowModal
          onClose={() => setCreateEscrowOpen(false)}
          onCreated={handleEscrowCreated}
        />
      )}

      {selectedEscrowId && (
        <EscrowDetailsModal
          escrowId={selectedEscrowId}
          onClose={() => setSelectedEscrowId(null)}
          onChanged={handleEscrowChanged}
        />
      )}
    </div>
  );
};
