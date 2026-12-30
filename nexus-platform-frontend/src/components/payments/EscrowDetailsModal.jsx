import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import {
  AlertCircle,
  ArrowRightLeft,
  Ban,
  CheckCircle2,
  Clock,
  Info,
  Loader2,
  Lock,
  RefreshCw,
  ShieldCheck,
  Undo2,
  X,
} from 'lucide-react';
import { Badge } from '../ui/Badge';
import { Button } from '../ui/Button';
import { Textarea } from '../ui/Textarea';
import { paymentsApi } from '../../api/payments';
import {
  normalizeEscrow,
  normalizeEscrowActivity,
} from '../../utils/apiModels';
import {
  escrowFlowSteps,
  escrowRoleLabel,
  escrowStatusLabel,
  escrowStatusVariant,
  formatWalletDateTime,
  formatWalletMoney,
  makeIdempotencyKey,
  paymentErrorMessage,
  paymentFieldErrors,
} from '../../utils/payments';
import { FundingDealFlow } from './FundingDealFlow';

const actionMeta = {
  fund: { label: 'Fund escrow', variant: 'primary' },
  requestRelease: { label: 'Request release', variant: 'accent' },
  release: { label: 'Approve release', variant: 'success' },
  refund: { label: 'Refund to funder', variant: 'secondary' },
  cancel: { label: 'Cancel escrow', variant: 'outline' },
};

const confirmCopy = {
  fund: 'Reserve simulated funds from your wallet into this escrow?',
  requestRelease: 'Request the funder to release these simulated escrow funds?',
  release: 'Release the reserved simulated funds to the beneficiary? This cannot be undone.',
  refund: 'Refund the reserved simulated funds to the funder? This cannot be undone.',
  cancel: 'Cancel this unfunded simulated escrow?',
};

const row = (label, value) => (
  <div className="rounded-lg bg-gray-50 p-3">
    <p className="text-[11px] uppercase tracking-wide text-gray-500">{label}</p>
    <p className="mt-1 text-sm font-medium text-gray-900">{value || '-'}</p>
  </div>
);

export const EscrowDetailsModal = ({ escrowId, onClose, onChanged }) => {
  const [escrow, setEscrow] = useState(null);
  const [activity, setActivity] = useState([]);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState('');
  const [actionError, setActionError] = useState('');
  const [success, setSuccess] = useState('');
  const [busyAction, setBusyAction] = useState('');
  const [confirming, setConfirming] = useState('');
  const [cancelReason, setCancelReason] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});
  const keys = useRef({});

  const load = useCallback(async () => {
    setIsLoading(true);
    setError('');

    try {
      const [detail, history] = await Promise.all([
        paymentsApi.escrow(escrowId),
        paymentsApi.escrowActivity(escrowId, { per_page: 50 }),
      ]);

      setEscrow(normalizeEscrow(detail));
      setActivity((history.data || []).map(normalizeEscrowActivity).filter(Boolean));
    } catch (loadError) {
      setError(paymentErrorMessage(loadError));
    } finally {
      setIsLoading(false);
    }
  }, [escrowId]);

  useEffect(() => {
    load();
  }, [load]);

  const keyFor = (action) => {
    if (!keys.current[action]) {
      keys.current[action] = makeIdempotencyKey();
    }

    return keys.current[action];
  };

  const refresh = async () => {
    const [detail, history] = await Promise.all([
      paymentsApi.escrow(escrowId),
      paymentsApi.escrowActivity(escrowId, { per_page: 50 }),
    ]);

    setEscrow(normalizeEscrow(detail));
    setActivity((history.data || []).map(normalizeEscrowActivity).filter(Boolean));
    onChanged?.();
  };

  const runAction = async (action) => {
    setBusyAction(action);
    setActionError('');
    setFieldErrors({});
    setSuccess('');

    try {
      if (action === 'fund') {
        await paymentsApi.fundEscrow(escrowId, keyFor('fund'));
      } else if (action === 'requestRelease') {
        await paymentsApi.requestEscrowRelease(escrowId);
      } else if (action === 'release') {
        await paymentsApi.releaseEscrow(escrowId, keyFor('release'));
      } else if (action === 'refund') {
        await paymentsApi.refundEscrow(escrowId, keyFor('refund'));
      } else if (action === 'cancel') {
        await paymentsApi.cancelEscrow(escrowId, cancelReason.trim());
      }

      setSuccess(`${actionMeta[action].label} completed in simulation.`);
      setConfirming('');
      setCancelReason('');
      await refresh();
    } catch (actionFailure) {
      const nextFieldErrors = action === 'cancel' ? paymentFieldErrors(actionFailure) : {};
      setFieldErrors(nextFieldErrors);
      if (Object.keys(nextFieldErrors).length === 0) {
        setActionError(paymentErrorMessage(actionFailure));
        setConfirming('');
      }
    } finally {
      setBusyAction('');
    }
  };

  const steps = useMemo(() => escrowFlowSteps(escrow), [escrow]);
  const permissions = escrow?.permissions || {};
  const allowed = ['fund', 'requestRelease', 'release', 'refund', 'cancel'].filter(
    (action) => permissions[action],
  );

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
      <div className="flex max-h-[92vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
        <div className="flex items-start justify-between gap-3 border-b border-gray-200 px-5 py-4">
          <div className="min-w-0">
            <div className="flex flex-wrap items-center gap-2">
              <h3 className="truncate text-lg font-semibold text-gray-900">
                {escrow?.deal?.title || 'Simulated escrow'}
              </h3>
              {escrow && (
                <Badge variant={escrowStatusVariant(escrow.status)} size="sm">
                  {escrowStatusLabel(escrow.status)}
                </Badge>
              )}
              <span className="rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-amber-700">
                Simulated / test only
              </span>
            </div>
            {escrow && (
              <p className="mt-1 text-sm text-gray-500">
                Escrow amount {formatWalletMoney(escrow.amount, escrow.currency)} ·{' '}
                {escrowRoleLabel(escrow.viewerRole)} · Escrow {escrow.id.slice(0, 12)}…
              </p>
            )}
          </div>
          <button
            type="button"
            onClick={onClose}
            className="rounded-full p-1 hover:bg-gray-100"
            aria-label="Close"
          >
            <X size={20} />
          </button>
        </div>

        <div className="flex-1 space-y-4 overflow-y-auto px-5 py-4">
          {isLoading && (
            <div className="flex items-center justify-center gap-2 py-12 text-sm text-gray-500">
              <Loader2 size={18} className="animate-spin" /> Loading simulated escrow…
            </div>
          )}

          {error && (
            <div className="flex items-start justify-between gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
              <span className="flex items-start gap-2">
                <AlertCircle size={16} className="mt-0.5" /> {error}
              </span>
              <Button size="xs" variant="outline" onClick={load}>
                Retry
              </Button>
            </div>
          )}

          {!isLoading && escrow && (
            <>
              {success && (
                <div className="flex items-center gap-2 rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-700">
                  <CheckCircle2 size={16} /> {success}
                </div>
              )}

              {actionError && (
                <div className="flex items-center gap-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                  <AlertCircle size={16} /> {actionError}
                </div>
              )}

              <FundingDealFlow
                steps={steps}
                dealName={escrow.deal?.title}
                totalAmount={formatWalletMoney(escrow.amount, escrow.currency)}
                totalAmountLabel={
                  escrow.isPartial ? 'Partial escrow amount' : 'Escrow amount'
                }
                completionTitle={
                  escrow.status === 'refunded'
                    ? 'Escrow refunded'
                    : escrow.status === 'cancelled'
                      ? 'Escrow cancelled'
                      : 'Deal Complete!'
                }
                completionDetail={
                  escrow.status === 'refunded'
                    ? 'Reserved simulated funds were returned to the funder.'
                    : escrow.status === 'cancelled'
                      ? 'No simulated funds were reserved for this escrow.'
                      : 'Simulated funds were released to the beneficiary.'
                }
              />

              {escrow.isPartial && escrow.deal && (
                <div className="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
                  <Info size={15} className="mt-0.5 flex-shrink-0" />
                  <span>
                    Partial escrow: {formatWalletMoney(escrow.amount, escrow.currency)} of the{' '}
                    {formatWalletMoney(
                      escrow.deal.proposedAmount,
                      escrow.deal.currency || escrow.currency,
                    )}{' '}
                    accepted deal amount is held in escrow. The escrow amount does not equal the
                    accepted deal amount.
                  </span>
                </div>
              )}

              <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {row('Escrow amount', formatWalletMoney(escrow.amount, escrow.currency))}
                {row(
                  'Deal amount (accepted)',
                  formatWalletMoney(
                    escrow.deal?.proposedAmount,
                    escrow.deal?.currency || escrow.currency,
                  ),
                )}
                {row('Escrow type', escrow.isPartial ? 'Partial escrow' : 'Full escrow')}
                {row('Currency', escrow.currency)}
                {row('Status', escrowStatusLabel(escrow.status))}
                {row('Funder', escrow.funder?.name)}
                {row('Beneficiary', escrow.beneficiary?.name)}
                {row('Initiated by', escrow.initiatedBy?.name)}
                {row('Created', formatWalletDateTime(escrow.createdAt))}
                {row('Funded', formatWalletDateTime(escrow.fundedAt))}
                {row(
                  'Released / refunded',
                  formatWalletDateTime(escrow.releasedAt || escrow.refundedAt),
                )}
              </div>

              {escrow.status === 'pending' && (
                <div className="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
                  <Clock size={15} className="mt-0.5 flex-shrink-0" />
                  <span>
                    This escrow is created but not funded. Only the investor (funder) can
                    reserve simulated funds from their wallet.
                  </span>
                </div>
              )}

              {escrow.cancellationReason && (
                <div className="flex items-start gap-2 rounded-lg border border-gray-200 bg-gray-50 p-3 text-xs text-gray-600">
                  <Ban size={15} className="mt-0.5 flex-shrink-0" />
                  <span>Cancellation reason: {escrow.cancellationReason}</span>
                </div>
              )}

              <div className="rounded-xl border border-gray-200">
                <div className="flex items-center justify-between border-b border-gray-200 px-4 py-3">
                  <h4 className="flex items-center gap-2 text-sm font-semibold text-gray-900">
                    <ShieldCheck size={16} className="text-primary-600" /> Escrow activity
                  </h4>
                  <span className="text-xs text-gray-500">{activity.length} entries</span>
                </div>
                <div className="divide-y divide-gray-100">
                  {activity.length === 0 ? (
                    <p className="px-4 py-6 text-center text-sm text-gray-400">
                      No activity recorded yet.
                    </p>
                  ) : (
                    activity.map((entry) => (
                      <div key={entry.id} className="flex items-start gap-3 px-4 py-3">
                        <span className="mt-0.5 rounded-full bg-primary-50 p-1.5 text-primary-600">
                          <ArrowRightLeft size={13} />
                        </span>
                        <div className="min-w-0 flex-1">
                          <p className="text-sm font-medium text-gray-900">
                            {entry.actionLabel || entry.action}
                          </p>
                          <p className="text-xs text-gray-500">
                            {entry.actor?.name || 'System'} ·{' '}
                            {formatWalletDateTime(entry.createdAt)}
                          </p>
                          {entry.newValues?.status && (
                            <p className="mt-1 text-[11px] text-gray-400">
                              Status → {escrowStatusLabel(entry.newValues.status)}
                            </p>
                          )}
                        </div>
                      </div>
                    ))
                  )}
                </div>
              </div>
            </>
          )}
        </div>

        {!isLoading && escrow && (
          <div className="border-t border-gray-200 bg-gray-50 px-5 py-4">
            {confirming ? (
              <div className="space-y-3">
                <div className="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                  <AlertCircle size={16} className="mt-0.5 flex-shrink-0" />
                  <span>{confirmCopy[confirming]}</span>
                </div>

                {confirming === 'cancel' && (
                  <Textarea
                    label="Cancellation reason (optional)"
                    placeholder="Reason (optional)"
                    value={cancelReason}
                    maxLength={500}
                    rows={2}
                    error={fieldErrors.reason || fieldErrors.cancellationReason}
                    helperText={`${cancelReason.length}/500 characters`}
                    onChange={(event) => {
                      setCancelReason(event.target.value);
                      setFieldErrors((previous) => ({
                        ...previous,
                        reason: undefined,
                        cancellationReason: undefined,
                      }));
                      setActionError('');
                    }}
                    fullWidth
                  />
                )}

                <div className="flex flex-wrap gap-2">
                  <Button
                    size="sm"
                    variant={actionMeta[confirming].variant}
                    isLoading={busyAction === confirming}
                    onClick={() => runAction(confirming)}
                    leftIcon={confirming === 'refund' ? <Undo2 size={14} /> : <Lock size={14} />}
                  >
                    Confirm {actionMeta[confirming].label.toLowerCase()}
                  </Button>
                  <Button
                    size="sm"
                    variant="outline"
                    onClick={() => {
                      setConfirming('');
                      setFieldErrors({});
                      setActionError('');
                    }}
                    disabled={Boolean(busyAction)}
                  >
                    Back
                  </Button>
                </div>
              </div>
            ) : allowed.length === 0 ? (
              <p className="text-sm text-gray-500">
                No simulated escrow actions are available to you in this state.
              </p>
            ) : (
              <div className="flex flex-wrap items-center gap-2">
                <span className="mr-1 text-xs text-gray-500">
                  {escrow.isTerminal ? 'This escrow is final.' : 'Available actions:'}
                </span>
                {allowed.map((action) => (
                  <Button
                    key={action}
                    size="sm"
                    variant={actionMeta[action].variant}
                    onClick={() => {
                      setConfirming(action);
                      setActionError('');
                      setSuccess('');
                    }}
                    leftIcon={
                      action === 'refund' ? (
                        <Undo2 size={14} />
                      ) : action === 'cancel' ? (
                        <Ban size={14} />
                      ) : action === 'release' ? (
                        <CheckCircle2 size={14} />
                      ) : (
                        <Lock size={14} />
                      )
                    }
                  >
                    {actionMeta[action].label}
                  </Button>
                ))}
                <Button
                  size="sm"
                  variant="ghost"
                  leftIcon={<RefreshCw size={14} />}
                  onClick={load}
                  disabled={Boolean(busyAction)}
                >
                  Refresh
                </Button>
              </div>
            )}
          </div>
        )}
      </div>
    </div>
  );
};
