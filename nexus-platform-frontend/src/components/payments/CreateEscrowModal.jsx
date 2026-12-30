import React, { useEffect, useRef, useState } from 'react';
import { Loader2, Lock, ShieldCheck, X } from 'lucide-react';
import { Button } from '../ui/Button';
import { Input } from '../ui/Input';
import { Select } from '../ui/Select';
import { FormAlert } from '../ui/FormAlert';
import { FieldError } from '../ui/FieldError';
import { dealsApi } from '../../api/deals';
import { paymentsApi } from '../../api/payments';
import { normalizeDeal } from '../../utils/apiModels';
import {
  formatWalletMoney,
  isPartialEscrowAmount,
  paymentErrorMessage,
  paymentFieldErrors,
  validateEscrowForm,
} from '../../utils/payments';

export const CreateEscrowModal = ({ onClose, onCreated }) => {
  const [deals, setDeals] = useState([]);
  const [selectedDealId, setSelectedDealId] = useState('');
  const [amount, setAmount] = useState('');
  const [isLoading, setIsLoading] = useState(true);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [error, setError] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});
  const dealRef = useRef(null);
  const amountRef = useRef(null);

  useEffect(() => {
    let active = true;

    const load = async () => {
      setIsLoading(true);
      setError('');

      try {
        const [dealResponse, escrowResponse] = await Promise.all([
          dealsApi.list({ status: 'accepted', per_page: 50 }),
          paymentsApi.escrows({ per_page: 50 }),
        ]);

        if (!active) return;

        const usedDealIds = new Set(
          (escrowResponse.data || []).map((escrow) => escrow.deal?.id).filter(Boolean),
        );

        const eligible = (dealResponse.data || [])
          .map(normalizeDeal)
          .filter((deal) => deal && !usedDealIds.has(deal.id));

        setDeals(eligible);

        if (eligible.length > 0) {
          setSelectedDealId(eligible[0].id);
          setAmount(eligible[0].proposedAmount);
        }
      } catch (loadError) {
        if (active) setError(paymentErrorMessage(loadError));
      } finally {
        if (active) setIsLoading(false);
      }
    };

    load();

    return () => {
      active = false;
    };
  }, []);

  const selectedDeal = deals.find((deal) => deal.id === selectedDealId) || null;

  const handleDealChange = (event) => {
    const deal = deals.find((item) => item.id === event.target.value) || null;
    setSelectedDealId(event.target.value);
    setAmount(deal?.proposedAmount || '');
    setFieldErrors({});
    setError('');
  };

  const handleAmountBlur = () => {
    const message =
      validateEscrowForm({
        dealId: selectedDealId,
        amount,
        currency: selectedDeal?.currency || '',
      }).amount || '';
    setFieldErrors((previous) => ({ ...previous, amount: message || undefined }));
  };

  const handleSubmit = async (event) => {
    event.preventDefault();
    setError('');

    const validationErrors = validateEscrowForm({
      dealId: selectedDealId,
      amount,
      currency: selectedDeal?.currency || '',
    });
    setFieldErrors(validationErrors);

    if (Object.keys(validationErrors).length > 0) {
      if (validationErrors.deal) {
        dealRef.current?.focus();
      } else if (validationErrors.amount) {
        amountRef.current?.focus();
      }
      return;
    }

    setIsSubmitting(true);

    try {
      const escrow = await paymentsApi.createEscrow(selectedDeal.id, {
        amount: amount.trim() || undefined,
        currency: selectedDeal.currency,
      });

      onCreated?.(escrow);
    } catch (submitError) {
      const nextFieldErrors = paymentFieldErrors(submitError);
      setFieldErrors(nextFieldErrors);
      if (Object.keys(nextFieldErrors).length === 0) {
        setError(paymentErrorMessage(submitError));
      }
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
      <div className="w-full max-w-md rounded-2xl bg-white shadow-2xl max-h-[92vh] overflow-y-auto">
        <div className="flex items-center justify-between border-b border-gray-200 px-5 py-4">
          <div className="flex items-center gap-2">
            <ShieldCheck size={18} className="text-primary-600" aria-hidden="true" />
            <h3 className="text-lg font-semibold text-gray-900">New simulated escrow</h3>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="rounded-full p-1 hover:bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
            aria-label="Close"
          >
            <X size={20} aria-hidden="true" />
          </button>
        </div>

        <form className="space-y-4 p-5" onSubmit={handleSubmit} noValidate>
          <div className="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
            <Lock size={15} className="mt-0.5 flex-shrink-0" aria-hidden="true" />
            <span>
              Escrow is available for accepted deals only. Reserving funds is a simulation and
              never moves real money.
            </span>
          </div>

          {error && <FormAlert>{error}</FormAlert>}

          {isLoading ? (
            <div className="flex items-center justify-center gap-2 py-8 text-sm text-gray-500">
              <Loader2 size={17} className="animate-spin" /> Loading accepted deals…
            </div>
          ) : deals.length === 0 ? (
            <div className="rounded-lg border border-gray-200 bg-gray-50 p-4 text-sm text-gray-600">
              You have no accepted deals without an escrow yet. Accept a deal first, then
              create its escrow here.
            </div>
          ) : (
            <>
              <Select
                ref={dealRef}
                id="escrow-deal"
                label="Accepted deal"
                value={selectedDealId}
                onChange={handleDealChange}
                error={fieldErrors.deal || fieldErrors.dealId}
                required
                fullWidth
                disabled={isSubmitting}
              >
                {deals.map((deal) => (
                  <option key={deal.id} value={deal.id}>
                    {deal.title} · {formatWalletMoney(deal.proposedAmount, deal.currency)}
                  </option>
                ))}
              </Select>

              {selectedDeal && (
                <div className="grid grid-cols-2 gap-3 rounded-lg bg-gray-50 p-3 text-sm">
                  <div>
                    <p className="text-[11px] uppercase tracking-wide text-gray-500">
                      Counterpart
                    </p>
                    <p className="mt-0.5 font-medium text-gray-900">
                      {selectedDeal.counterpart?.name || '-'}
                    </p>
                  </div>
                  <div>
                    <p className="text-[11px] uppercase tracking-wide text-gray-500">
                      Deal amount
                    </p>
                    <p className="mt-0.5 font-medium text-gray-900">
                      {formatWalletMoney(
                        selectedDeal.proposedAmount,
                        selectedDeal.currency,
                      )}
                    </p>
                  </div>
                </div>
              )}

              <Input
                ref={amountRef}
                label={`Escrow amount (${selectedDeal?.currency || 'USD'})`}
                type="text"
                inputMode="decimal"
                value={amount}
                onChange={(event) => {
                  setAmount(event.target.value);
                  setFieldErrors((previous) => ({ ...previous, amount: undefined }));
                  setError('');
                }}
                onBlur={handleAmountBlur}
                error={fieldErrors.amount}
                startAdornment={
                  <span className="text-gray-500">{selectedDeal?.currency || 'USD'}</span>
                }
                helperText="Partial escrows are allowed; the escrow amount cannot exceed the accepted deal amount."
                fullWidth
                required
                disabled={isSubmitting}
              />

              {selectedDeal &&
                isPartialEscrowAmount(amount, selectedDeal.proposedAmount) && (
                  <p className="text-xs text-primary-700">
                    This creates a partial escrow of{' '}
                    {formatWalletMoney(amount.trim(), selectedDeal.currency)}; the accepted deal
                    amount remains{' '}
                    {formatWalletMoney(selectedDeal.proposedAmount, selectedDeal.currency)}.
                  </p>
                )}

              {fieldErrors.currency && (
                <FieldError id="escrow-currency-error">{fieldErrors.currency}</FieldError>
              )}

              <div className="flex gap-2 pt-1">
                <Button
                  type="submit"
                  fullWidth
                  isLoading={isSubmitting}
                  leftIcon={<ShieldCheck size={15} />}
                >
                  Create escrow
                </Button>
                <Button type="button" variant="outline" onClick={onClose} disabled={isSubmitting}>
                  Cancel
                </Button>
              </div>
            </>
          )}
        </form>
      </div>
    </div>
  );
};
