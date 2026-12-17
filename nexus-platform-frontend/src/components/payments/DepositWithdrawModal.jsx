import React, { useEffect, useState } from 'react';
import { AlertCircle, ArrowDownLeft, ArrowUpRight, CheckCircle2, X } from 'lucide-react';
import { Button } from '../ui/Button';
import { Input } from '../ui/Input';
import { paymentsApi } from '../../api/payments';
import {
  formatWalletMoney,
  makeIdempotencyKey,
  paymentErrorMessage,
  paymentFieldErrors,
  walletCurrencyOptions,
} from '../../utils/payments';

const Modal = ({ title, icon, onClose, children }) => (
  <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
    <div className="w-full max-w-md rounded-2xl bg-white shadow-2xl">
      <div className="flex items-center justify-between border-b border-gray-200 px-5 py-4">
        <div className="flex items-center gap-2">
          {icon}
          <h3 className="text-lg font-semibold text-gray-900">{title}</h3>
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
      <div className="p-5">{children}</div>
    </div>
  </div>
);

export const DepositWithdrawModal = ({ mode, wallet, onClose, onCompleted }) => {
  const isDeposit = mode === 'deposit';
  const [form, setForm] = useState({
    amount: '',
    currency: wallet?.currency || 'USD',
    note: '',
  });
  const [fieldErrors, setFieldErrors] = useState({});
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [idempotencyKey, setIdempotencyKey] = useState(makeIdempotencyKey);

  useEffect(() => {
    setForm({
      amount: '',
      currency: wallet?.currency || 'USD',
      note: '',
    });
    setFieldErrors({});
    setError('');
    setSuccess('');
    setIdempotencyKey(makeIdempotencyKey());
  }, [mode, wallet?.currency]);

  const setField = (key) => (event) => {
    setForm((previous) => ({ ...previous, [key]: event.target.value }));
    setFieldErrors((previous) => ({ ...previous, [key]: undefined }));
    setError('');
  };

  const handleSubmit = async (event) => {
    event.preventDefault();
    setError('');
    setFieldErrors({});
    setIsSubmitting(true);

    try {
      const payload = {
        amount: form.amount.trim(),
        currency: form.currency,
        note: form.note.trim() || undefined,
        idempotencyKey,
      };

      const response = isDeposit
        ? await paymentsApi.deposit(payload)
        : await paymentsApi.withdraw(payload);

      setSuccess(
        isDeposit
          ? 'Simulated deposit recorded. No real money moved.'
          : 'Simulated withdrawal recorded. No real money moved.',
      );
      setIdempotencyKey(makeIdempotencyKey());
      setForm((previous) => ({ ...previous, amount: '', note: '' }));
      onCompleted?.(response);
    } catch (submitError) {
      setFieldErrors(paymentFieldErrors(submitError));
      setError(paymentErrorMessage(submitError));
    } finally {
      setIsSubmitting(false);
    }
  };

  const available = wallet ? formatWalletMoney(wallet.balance, form.currency) : '-';

  return (
    <Modal
      title={isDeposit ? 'Simulated deposit' : 'Simulated withdrawal'}
      icon={
        isDeposit ? (
          <ArrowDownLeft size={18} className="text-green-600" />
        ) : (
          <ArrowUpRight size={18} className="text-red-500" />
        )
      }
      onClose={onClose}
    >
      <form className="space-y-4" onSubmit={handleSubmit}>
        <div className="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
          <AlertCircle size={15} className="mt-0.5 flex-shrink-0" />
          <span>
            This is a simulation for testing only. No payment gateway, bank account, or real
            money is involved.
          </span>
        </div>

        {success && (
          <div className="flex items-center gap-2 rounded-lg border border-green-200 bg-green-50 px-3 py-2 text-sm text-green-700">
            <CheckCircle2 size={15} />
            {success}
          </div>
        )}

        {error && (
          <div className="flex items-center gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">
            <AlertCircle size={15} />
            {error}
          </div>
        )}

        {!isDeposit && (
          <div className="rounded-lg bg-gray-50 p-3 text-sm text-gray-600">
            Available balance:{' '}
            <span className="font-semibold text-gray-900">{available}</span>
          </div>
        )}

        <div>
          <label className="mb-1 block text-sm font-medium text-gray-700" htmlFor="wallet-currency">
            Currency
          </label>
          <select
            id="wallet-currency"
            className="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary-500 focus:outline-none"
            value={form.currency}
            onChange={setField('currency')}
            disabled={isSubmitting}
          >
            {walletCurrencyOptions.map((currency) => (
              <option key={currency.value} value={currency.value}>
                {currency.label}
              </option>
            ))}
          </select>
        </div>

        <Input
          label={`Amount (${form.currency})`}
          type="text"
          inputMode="decimal"
          placeholder="0.00"
          value={form.amount}
          onChange={setField('amount')}
          error={fieldErrors.amount}
          startAdornment={<span className="text-gray-500">{form.currency}</span>}
          fullWidth
          disabled={isSubmitting}
        />

        <Input
          label="Note (optional)"
          type="text"
          placeholder="Purpose of this simulated entry"
          value={form.note}
          onChange={setField('note')}
          error={fieldErrors.note}
          fullWidth
          maxLength={255}
          disabled={isSubmitting}
        />

        {fieldErrors.idempotencyKey && (
          <p className="text-sm text-error-500">{fieldErrors.idempotencyKey}</p>
        )}
        {fieldErrors.currency && (
          <p className="text-sm text-error-500">{fieldErrors.currency}</p>
        )}

        <div className="flex gap-2 pt-1">
          <Button
            type="submit"
            fullWidth
            variant={isDeposit ? 'primary' : 'error'}
            isLoading={isSubmitting}
            leftIcon={isDeposit ? <ArrowDownLeft size={15} /> : <ArrowUpRight size={15} />}
          >
            {isDeposit ? 'Record simulated deposit' : 'Record simulated withdrawal'}
          </Button>
          <Button type="button" variant="outline" onClick={onClose} disabled={isSubmitting}>
            Close
          </Button>
        </div>
      </form>
    </Modal>
  );
};
