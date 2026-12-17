import React from 'react';
import {
  ArrowDownLeft,
  ArrowUpRight,
  ChevronLeft,
  ChevronRight,
  Lock,
  RefreshCw,
  Search,
} from 'lucide-react';
import { Badge } from '../ui/Badge';
import { Card, CardBody, CardHeader } from '../ui/Card';
import { Button } from '../ui/Button';
import {
  formatWalletDate,
  isTransactionCredit,
  transactionTypeLabel,
  transactionTypeVariant,
  walletCurrencyLabel,
} from '../../utils/payments';

const typeIcon = {
  deposit: <ArrowDownLeft size={15} className="text-green-600" />,
  withdrawal: <ArrowUpRight size={15} className="text-red-500" />,
  escrow_reserve: <Lock size={15} className="text-yellow-600" />,
  escrow_release: <ArrowDownLeft size={15} className="text-primary-600" />,
  escrow_refund: <RefreshCw size={15} className="text-secondary-600" />,
};

const statusVariant = {
  completed: 'success',
  pending: 'warning',
  failed: 'error',
};

const fmt = (amount, currency) =>
  Number(amount || 0).toLocaleString(undefined, {
    style: 'currency',
    currency: currency || 'USD',
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });

export const TransactionTable = ({
  transactions = [],
  meta = {},
  page = 1,
  onPageChange,
  isLoading = false,
  error = '',
  filters = {},
  onFilterChange,
}) => {
  const search = (filters.search || '').toLowerCase();

  const filtered = transactions.filter((transaction) => {
    if (!search) return true;

    return [transaction.description, transaction.typeLabel, transaction.dealId, transaction.escrowId]
      .filter(Boolean)
      .some((value) => String(value).toLowerCase().includes(search));
  });

  const total = meta.total ?? transactions.length;
  const lastPage = meta.lastPage ?? 1;

  const setFilter = (key) => (event) =>
    onFilterChange?.({ ...filters, [key]: event.target.value });

  return (
    <Card>
      <CardHeader>
        <div className="flex flex-col gap-3">
          <div className="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
            <div>
              <h2 className="text-lg font-semibold text-gray-900">Transaction History</h2>
              <p className="text-xs text-gray-500">
                Every entry is simulated test money and kept in an append-only ledger.
              </p>
            </div>
            <span className="w-fit rounded-full bg-amber-50 px-2.5 py-1 text-xs font-semibold text-amber-700">
              SIMULATED / TEST ONLY
            </span>
          </div>

          <div className="flex flex-wrap gap-2">
            <div className="relative">
              <Search size={14} className="absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400" />
              <input
                className="w-44 rounded-lg border border-gray-300 py-1.5 pl-8 pr-3 text-sm focus:border-primary-500 focus:outline-none"
                placeholder="Search this page..."
                value={filters.search || ''}
                onChange={setFilter('search')}
              />
            </div>
            <select
              className="rounded-lg border border-gray-300 px-2 py-1.5 text-sm focus:border-primary-500 focus:outline-none"
              value={filters.type || 'all'}
              onChange={setFilter('type')}
            >
              <option value="all">All types</option>
              <option value="deposit">Deposits</option>
              <option value="withdrawal">Withdrawals</option>
              <option value="escrow_reserve">Escrow reserves</option>
              <option value="escrow_release">Escrow releases</option>
              <option value="escrow_refund">Escrow refunds</option>
            </select>
            <select
              className="rounded-lg border border-gray-300 px-2 py-1.5 text-sm focus:border-primary-500 focus:outline-none"
              value={filters.status || 'all'}
              onChange={setFilter('status')}
            >
              <option value="all">All statuses</option>
              <option value="completed">Completed</option>
              <option value="pending">Pending</option>
              <option value="failed">Failed</option>
            </select>
            <input
              type="date"
              aria-label="From date"
              className="rounded-lg border border-gray-300 px-2 py-1.5 text-sm focus:border-primary-500 focus:outline-none"
              value={filters.from || ''}
              onChange={setFilter('from')}
            />
            <input
              type="date"
              aria-label="To date"
              className="rounded-lg border border-gray-300 px-2 py-1.5 text-sm focus:border-primary-500 focus:outline-none"
              value={filters.to || ''}
              onChange={setFilter('to')}
            />
          </div>
        </div>
      </CardHeader>

      <CardBody className="p-0">
        {error && (
          <div className="border-b border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            {error}
          </div>
        )}

        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead>
              <tr className="border-b border-gray-200 bg-gray-50">
                {['Type', 'Description', 'Amount', 'Balance after', 'Status', 'Date'].map((heading) => (
                  <th
                    key={heading}
                    className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500"
                  >
                    {heading}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody className="divide-y divide-gray-100">
              {isLoading ? (
                <tr>
                  <td colSpan={6} className="py-10 text-center text-gray-500">
                    Loading simulated transactions…
                  </td>
                </tr>
              ) : filtered.length === 0 ? (
                <tr>
                  <td colSpan={6} className="py-10 text-center text-gray-400">
                    No simulated transactions match these filters.
                  </td>
                </tr>
              ) : (
                filtered.map((transaction) => {
                  const credit = isTransactionCredit(transaction.type);

                  return (
                    <tr key={transaction.id} className="transition-colors hover:bg-gray-50">
                      <td className="px-4 py-3">
                        <div className="flex items-center gap-2">
                          <span className="rounded-lg bg-gray-100 p-1.5">
                            {typeIcon[transaction.type] || <RefreshCw size={15} className="text-gray-500" />}
                          </span>
                          <span className="capitalize text-gray-700">
                            {transactionTypeLabel(transaction.type)}
                          </span>
                        </div>
                      </td>
                      <td className="max-w-[260px] px-4 py-3 text-gray-600">
                        <p className="truncate">{transaction.description || 'Simulated ledger entry'}</p>
                        {(transaction.dealId || transaction.escrowId) && (
                          <p className="mt-0.5 truncate text-[11px] text-gray-400">
                            {transaction.dealId ? `Deal ${transaction.dealId}` : ''}
                            {transaction.dealId && transaction.escrowId ? ' · ' : ''}
                            {transaction.escrowId ? `Escrow ${transaction.escrowId}` : ''}
                          </p>
                        )}
                      </td>
                      <td className="whitespace-nowrap px-4 py-3">
                        <span className={`font-semibold ${credit ? 'text-green-600' : 'text-red-600'}`}>
                          {credit ? '+' : '-'}
                          {fmt(transaction.amount, transaction.currency)}
                        </span>
                        <p className="text-[11px] text-gray-400">
                          {walletCurrencyLabel(transaction.currency)}
                        </p>
                      </td>
                      <td className="whitespace-nowrap px-4 py-3 text-gray-600">
                        {fmt(transaction.balanceAfter, transaction.currency)}
                      </td>
                      <td className="px-4 py-3">
                        <Badge variant={statusVariant[transaction.status] || 'gray'} size="sm">
                          {transaction.statusLabel || transaction.status}
                        </Badge>
                      </td>
                      <td className="whitespace-nowrap px-4 py-3 text-gray-500">
                        {formatWalletDate(transaction.createdAt)}
                      </td>
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>

        <div className="flex flex-col items-center justify-between gap-2 border-t border-gray-200 px-4 py-3 sm:flex-row">
          <p className="text-xs text-gray-500">
            {total} simulated transaction{total === 1 ? '' : 's'}
          </p>
          <div className="flex items-center gap-2">
            <Button
              size="sm"
              variant="outline"
              leftIcon={<ChevronLeft size={14} />}
              disabled={page <= 1 || isLoading}
              onClick={() => onPageChange?.(page - 1)}
            >
              Previous
            </Button>
            <span className="text-xs text-gray-500">
              Page {page} of {lastPage}
            </span>
            <Button
              size="sm"
              variant="outline"
              rightIcon={<ChevronRight size={14} />}
              disabled={page >= lastPage || isLoading}
              onClick={() => onPageChange?.(page + 1)}
            >
              Next
            </Button>
          </div>
        </div>
      </CardBody>
    </Card>
  );
};
