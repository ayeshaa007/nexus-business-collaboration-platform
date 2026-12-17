import React, { useCallback, useEffect, useMemo, useState } from 'react';
import {
  AlertCircle,
  CheckCircle2,
  Clock,
  Filter,
  Loader2,
  Plus,
  RefreshCw,
  Search,
  TrendingUp,
  Users,
  XCircle,
} from 'lucide-react';
import { Card, CardBody } from '../../components/ui/Card';
import { Input } from '../../components/ui/Input';
import { Button } from '../../components/ui/Button';
import { Badge } from '../../components/ui/Badge';
import { DealCard } from '../../components/deals/DealCard';
import { CreateDealModal } from '../../components/deals/CreateDealModal';
import { DealDetailsModal } from '../../components/deals/DealDetailsModal';
import { dealsApi } from '../../api/deals';
import { normalizeDeal } from '../../utils/apiModels';
import { useAuth } from '../../context/AuthContext';
import {
  dealErrorMessage,
  dealStatusLabel,
  dealStatuses,
} from '../../utils/deals';

const emptyMeta = { currentPage: 1, lastPage: 1, total: 0, perPage: 50 };
const emptyFilters = { role: 'all', statuses: [], from: '', to: '' };

export const DealsPage = () => {
  const { user } = useAuth();
  const [deals, setDeals] = useState([]);
  const [meta, setMeta] = useState(emptyMeta);
  const [page, setPage] = useState(1);
  const [filters, setFilters] = useState(emptyFilters);
  const [searchInput, setSearchInput] = useState('');
  const [search, setSearch] = useState('');
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');
  const [transitionError, setTransitionError] = useState('');
  const [isTransitioning, setIsTransitioning] = useState(false);
  const [draggingDeal, setDraggingDeal] = useState(null);
  const [createOpen, setCreateOpen] = useState(false);
  const [selectedDealId, setSelectedDealId] = useState(null);

  useEffect(() => {
    const handle = window.setTimeout(() => {
      setSearch(searchInput.trim());
      setPage(1);
    }, 350);

    return () => window.clearTimeout(handle);
  }, [searchInput]);

  const loadDeals = useCallback(async () => {
    setIsLoading(true);
    setError('');

    try {
      const response = await dealsApi.list({
        search: search || undefined,
        role: filters.role !== 'all' ? filters.role : undefined,
        status: filters.statuses.length > 0 ? filters.statuses.join(',') : undefined,
        from: filters.from || undefined,
        to: filters.to || undefined,
        page,
        per_page: 50,
      });

      setDeals((response.data || []).map(normalizeDeal).filter(Boolean));
      setMeta(response.meta?.pagination || emptyMeta);
    } catch (loadError) {
      setDeals([]);
      setMeta(emptyMeta);
      setError(dealErrorMessage(loadError));
    } finally {
      setIsLoading(false);
    }
  }, [search, filters.role, filters.statuses, filters.from, filters.to, page]);

  useEffect(() => {
    loadDeals();
  }, [loadDeals]);

  const visibleStatuses = useMemo(
    () =>
      filters.statuses.length > 0
        ? dealStatuses.filter((status) => filters.statuses.includes(status.value))
        : dealStatuses,
    [filters.statuses],
  );

  const stats = useMemo(() => {
    const active = deals.filter((deal) => deal.isActive).length;
    const accepted = deals.filter((deal) => deal.status === 'accepted').length;
    const closed = deals.filter((deal) => deal.status === 'closed').length;

    return [
      {
        label: 'Matching deals',
        value: meta.total ?? deals.length,
        icon: <Users size={20} className="text-primary-600" />,
        bg: 'bg-primary-100',
      },
      {
        label: 'Active pipeline',
        value: active,
        icon: <TrendingUp size={20} className="text-secondary-600" />,
        bg: 'bg-secondary-100',
      },
      {
        label: 'Accepted',
        value: accepted,
        icon: <CheckCircle2 size={20} className="text-success-600" />,
        bg: 'bg-green-100',
      },
      {
        label: 'Closed',
        value: closed,
        icon: <XCircle size={20} className="text-gray-500" />,
        bg: 'bg-gray-100',
      },
    ];
  }, [deals, meta.total]);

  const updateFilter = (key, value) => {
    setFilters((previous) => ({ ...previous, [key]: value }));
    setPage(1);
  };

  const toggleStatus = (status) => {
    setFilters((previous) => ({
      ...previous,
      statuses: previous.statuses.includes(status)
        ? previous.statuses.filter((value) => value !== status)
        : [...previous.statuses, status],
    }));
    setPage(1);
  };

  const clearFilters = () => {
    setFilters(emptyFilters);
    setSearchInput('');
    setSearch('');
    setPage(1);
  };

  const handleCreated = async (deal) => {
    setCreateOpen(false);
    setSuccess(
      deal
        ? `Created "${deal.title}" and notified the counterpart.`
        : 'Deal created and counterpart notified.',
    );
    setTransitionError('');
    setPage(1);
    await loadDeals();

    if (deal?.id) {
      setSelectedDealId(deal.id);
    }
  };

  const canDropOn = (status) =>
    Boolean(
      draggingDeal?.permissions?.transition &&
        draggingDeal.allowedTransitions?.some((transition) => transition.value === status),
    );

  const handleDragStart = (event, deal) => {
    if (!deal.permissions?.transition) return;

    event.dataTransfer.setData('text/plain', deal.id);
    event.dataTransfer.effectAllowed = 'move';
    setDraggingDeal(deal);
    setTransitionError('');
  };

  const handleDragEnd = () => {
    setDraggingDeal(null);
  };

  const handleDragOver = (event, status) => {
    if (!canDropOn(status)) return;

    event.preventDefault();
    event.dataTransfer.dropEffect = 'move';
  };

  const handleDrop = async (event, status) => {
    event.preventDefault();

    const deal = draggingDeal;
    setDraggingDeal(null);

    if (!deal || !canDropOn(status)) return;

    setIsTransitioning(true);
    setTransitionError('');
    setSuccess('');

    try {
      const response = await dealsApi.transition(deal.id, status);
      const updated = normalizeDeal(response);
      setSuccess(`"${deal.title}" moved to ${updated?.statusLabel || dealStatusLabel(status)}.`);
      await loadDeals();
    } catch (dropError) {
      setTransitionError(dealErrorMessage(dropError));
    } finally {
      setIsTransitioning(false);
    }
  };

  const hasActiveFilters =
    filters.role !== 'all' ||
    filters.statuses.length > 0 ||
    Boolean(filters.from) ||
    Boolean(filters.to) ||
    Boolean(search);

  return (
    <div className="space-y-6 animate-fade-in">
      <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Investment Deals</h1>
          <p className="text-gray-600">
            Track proposals, due diligence, negotiations, and closed deals
          </p>
        </div>
        {user?.role !== 'admin' && (
          <Button leftIcon={<Plus size={18} />} onClick={() => setCreateOpen(true)}>
            New Deal
          </Button>
        )}
      </div>

      {user?.role === 'admin' && (
        <div className="flex items-start gap-2 rounded-lg border border-gray-200 bg-gray-50 p-3 text-sm text-gray-600">
          <AlertCircle size={16} className="mt-0.5 flex-shrink-0" />
          <span>
            Administrator accounts cannot participate in deals, so no deal pipeline is shown.
          </span>
        </div>
      )}

      {success && (
        <div className="flex items-start gap-2 rounded-lg border border-success-500/40 bg-success-50 p-3 text-sm text-success-700">
          <CheckCircle2 size={16} className="mt-0.5 flex-shrink-0" />
          <span>{success}</span>
        </div>
      )}

      {(error || transitionError) && (
        <div className="flex flex-wrap items-start justify-between gap-2 rounded-lg border border-error-500/40 bg-error-50 p-3 text-sm text-error-700">
          <span className="flex items-start gap-2">
            <AlertCircle size={16} className="mt-0.5 flex-shrink-0" />
            <span>{error || transitionError}</span>
          </span>
          <Button
            variant="outline"
            size="xs"
            leftIcon={<RefreshCw size={12} />}
            onClick={loadDeals}
            disabled={isLoading}
          >
            Retry
          </Button>
        </div>
      )}

      {user?.role !== 'admin' && (
        <div className="grid grid-cols-1 gap-4 md:grid-cols-4">
          {stats.map((stat) => (
            <Card key={stat.label}>
              <CardBody>
                <div className="flex items-center">
                  <div className={`mr-3 rounded-lg p-3 ${stat.bg}`}>{stat.icon}</div>
                  <div>
                    <p className="text-sm text-gray-600">{stat.label}</p>
                    <p className="text-lg font-semibold text-gray-900">{stat.value}</p>
                  </div>
                </div>
              </CardBody>
            </Card>
          ))}
        </div>
      )}

      <div className="space-y-3 rounded-lg border border-gray-200 bg-white p-4 shadow-sm">
        <div className="flex flex-col gap-3 lg:flex-row">
          <div className="w-full lg:w-1/2">
            <Input
              placeholder="Search by deal title, description, or party name..."
              value={searchInput}
              onChange={(event) => setSearchInput(event.target.value)}
              startAdornment={<Search size={18} />}
              fullWidth
            />
          </div>

          <div className="flex flex-1 flex-col gap-3 sm:flex-row sm:items-center">
            <label className="flex items-center gap-2 text-sm text-gray-600">
              <Filter size={16} className="flex-shrink-0 text-gray-500" />
              <select
                value={filters.role}
                onChange={(event) => updateFilter('role', event.target.value)}
                className="rounded-md border border-gray-300 bg-white px-2 py-2 text-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/50"
              >
                <option value="all">All deals</option>
                <option value="entrepreneur">As entrepreneur</option>
                <option value="investor">As investor</option>
              </select>
            </label>

            <label className="flex items-center gap-2 text-sm text-gray-600">
              <Clock size={16} className="flex-shrink-0 text-gray-500" />
              <input
                type="date"
                value={filters.from}
                onChange={(event) => updateFilter('from', event.target.value)}
                aria-label="Created from"
                className="rounded-md border border-gray-300 px-2 py-2 text-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/50"
              />
              <span className="text-gray-400">to</span>
              <input
                type="date"
                value={filters.to}
                onChange={(event) => updateFilter('to', event.target.value)}
                aria-label="Created to"
                className="rounded-md border border-gray-300 px-2 py-2 text-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/50"
              />
            </label>

            {hasActiveFilters && (
              <Button variant="ghost" size="sm" onClick={clearFilters}>
                Clear filters
              </Button>
            )}
          </div>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <span className="text-xs font-medium uppercase tracking-wide text-gray-500">
            Status
          </span>
          {dealStatuses.map((status) => (
            <Badge
              key={status.value}
              variant={filters.statuses.includes(status.value) ? status.variant : 'gray'}
              className="cursor-pointer"
              onClick={() => toggleStatus(status.value)}
            >
              {status.label}
            </Badge>
          ))}
        </div>
      </div>

      {isTransitioning && (
        <p className="flex items-center gap-2 text-sm text-gray-500">
          <Loader2 size={16} className="animate-spin" /> Updating deal status...
        </p>
      )}

      {isLoading ? (
        <Card>
          <CardBody className="flex items-center justify-center gap-2 py-16 text-sm text-gray-500">
            <Loader2 size={20} className="animate-spin" />
            Loading deal pipeline...
          </CardBody>
        </Card>
      ) : error ? (
        <Card>
          <CardBody className="py-16 text-center">
            <AlertCircle size={28} className="mx-auto mb-3 text-error-500" />
            <p className="text-sm text-gray-700">{error}</p>
            <Button variant="outline" className="mt-4" onClick={loadDeals}>
              Try again
            </Button>
          </CardBody>
        </Card>
      ) : deals.length === 0 ? (
        <Card>
          <CardBody className="py-16 text-center">
            <div className="mx-auto mb-4 inline-flex h-16 w-16 items-center justify-center rounded-full bg-gray-100">
              <TrendingUp size={24} className="text-gray-500" />
            </div>
            <p className="text-gray-700">
              {hasActiveFilters
                ? 'No deals match your filters.'
                : 'No deals yet. Create a proposal to start your pipeline.'}
            </p>
            <div className="mt-4 flex justify-center gap-2">
              {hasActiveFilters && (
                <Button variant="outline" onClick={clearFilters}>
                  Clear filters
                </Button>
              )}
              {user?.role !== 'admin' && !hasActiveFilters && (
                <Button leftIcon={<Plus size={16} />} onClick={() => setCreateOpen(true)}>
                  New Deal
                </Button>
              )}
            </div>
          </CardBody>
        </Card>
      ) : (
        <div className="-mx-4 overflow-x-auto px-4 pb-2">
          <div className="flex min-w-max gap-4">
            {visibleStatuses.map((status) => {
              const columnDeals = deals.filter((deal) => deal.status === status.value);
              const isDropTarget = canDropOn(status.value);

              return (
                <div
                  key={status.value}
                  onDragOver={(event) => handleDragOver(event, status.value)}
                  onDrop={(event) => handleDrop(event, status.value)}
                  className={`w-72 flex-shrink-0 rounded-xl border bg-gray-50 transition ${
                    isDropTarget
                      ? 'border-primary-400 ring-2 ring-primary-200'
                      : 'border-gray-200'
                  }`}
                >
                  <div className="flex items-center justify-between border-b border-gray-200 px-3 py-2">
                    <div className="flex items-center gap-2">
                      <span
                        className={`h-2.5 w-2.5 rounded-full ${
                          status.variant === 'success'
                            ? 'bg-success-500'
                            : status.variant === 'error'
                              ? 'bg-error-500'
                              : status.variant === 'secondary'
                                ? 'bg-secondary-500'
                                : status.variant === 'accent'
                                  ? 'bg-accent-500'
                                  : status.variant === 'primary'
                                    ? 'bg-primary-500'
                                    : 'bg-gray-400'
                        }`}
                      />
                      <h2 className="text-sm font-semibold text-gray-800">{status.label}</h2>
                    </div>
                    <span className="rounded-full bg-white px-2 py-0.5 text-xs font-medium text-gray-600">
                      {columnDeals.length}
                    </span>
                  </div>

                  <div className="min-h-[140px] space-y-2 p-2">
                    {columnDeals.length === 0 ? (
                      <p className="px-1 py-6 text-center text-xs text-gray-400">
                        {isDropTarget ? 'Drop here to update status' : 'No deals'}
                      </p>
                    ) : (
                      columnDeals.map((deal) => (
                        <DealCard
                          key={deal.id}
                          deal={deal}
                          isDragging={draggingDeal?.id === deal.id}
                          onOpen={(selected) => setSelectedDealId(selected.id)}
                          onDragStart={handleDragStart}
                          onDragEnd={handleDragEnd}
                        />
                      ))
                    )}
                  </div>
                </div>
              );
            })}
          </div>
        </div>
      )}

      {!isLoading && !error && meta.lastPage > 1 && (
        <div className="flex items-center justify-between border-t border-gray-200 pt-4">
          <Button
            variant="outline"
            size="sm"
            disabled={meta.currentPage <= 1}
            onClick={() => setPage((value) => Math.max(1, value - 1))}
          >
            Previous
          </Button>
          <span className="text-sm text-gray-600">
            Page {meta.currentPage} of {meta.lastPage}
          </span>
          <Button
            variant="outline"
            size="sm"
            disabled={meta.currentPage >= meta.lastPage}
            onClick={() => setPage((value) => Math.min(meta.lastPage, value + 1))}
          >
            Next
          </Button>
        </div>
      )}

      {user?.role !== 'admin' && (
        <CreateDealModal
          isOpen={createOpen}
          userRole={user?.role}
          onClose={() => setCreateOpen(false)}
          onCreated={handleCreated}
        />
      )}

      <DealDetailsModal
        isOpen={Boolean(selectedDealId)}
        dealId={selectedDealId}
        onClose={() => setSelectedDealId(null)}
        onChanged={loadDeals}
      />
    </div>
  );
};
