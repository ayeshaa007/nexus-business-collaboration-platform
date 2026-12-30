import React, { useEffect, useRef, useState } from 'react';
import { AlertCircle, ArrowDownLeft, ArrowUpRight, X } from 'lucide-react';
import { Button } from '../ui/Button';
import { Input } from '../ui/Input';
import { Select } from '../ui/Select';
import { FormAlert } from '../ui/FormAlert';
import { FieldError } from '../ui/FieldError';
import { paymentsApi } from '../../api/payments';
import {
  formatWalletMoney,
  makeIdempotencyKey,
  paymentErrorMessage,
  paymentFieldErrors,
  validateWalletEntryForm,
  walletCurrencyOptions,
} from '../../utils/payments';

const Modal = ({ title, icon, onClose, children }) => (
  <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
    <div className="w-full max-w-md rounded-2xl bg-white shadow-2xl max-h-[92vh] overflow-y-auto">
      <div className="flex items-center justify-between border-b border-gray-200 px-5 py-4">
        <div className="flex items-center gap-2">
          {icon}
          <h3 className="text-lg font-semibold text-gray-900">{title}</h3>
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
  const amountRef = useRef(null);
  const currencyRef = useRef(null);
  const noteRef = useRef(null);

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
    setSuccess('');
  };

  const handleBlur = (field) => () => {
    const message = validateWalletEntryForm(form)[field] || '';
    setFieldErrors((previous) => ({ ...previous, [field]: message || undefined }));
  };

  const handleSubmit = async (event) => {
    event.preventDefault();
    setError('');
    setSuccess('');

    const validationErrors = validateWalletEntryForm(form);
    setFieldErrors(validationErrors);

    if (Object.keys(validationErrors).length > 0) {
      const focusOrder = [
        ['amount', amountRef],
        ['currency', currencyRef],
        ['note', noteRef],
      ];
      const firstInvalid = focusOrder.find(([field]) => validationErrors[field]);
      firstInvalid?.[1].current?.focus();
      return;
    }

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
      const nextFieldErrors = paymentFieldErrors(submitError);
      setFieldErrors(nextFieldErrors);
      if (Object.keys(nextFieldErrors).length === 0) {
        setError(paymentErrorMessage(submitError));
      }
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
          <ArrowDownLeft size={18} className="text-green-600" aria-hidden="true" />
        ) : (
          <ArrowUpRight size={18} className="text-red-500" aria-hidden="true" />
        )
      }
      onClose={onClose}
    >
      <form className="space-y-4" onSubmit={handleSubmit} noValidate>
        <div className="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
          <AlertCircle size={15} className="mt-0.5 flex-shrink-0" aria-hidden="true" />
          <span>
            This is a simulation for testing only. No payment gateway, bank account, or real
            money is involved.
          </span>
        </div>

        {success && <FormAlert variant="success">{success}</FormAlert>}
        {error && <FormAlert>{error}</FormAlert>}

        {!isDeposit && (
          <div className="rounded-lg bg-gray-50 p-3 text-sm text-gray-600">
            Available balance:{' '}
            <span className="font-semibold text-gray-900">{available}</span>
          </div>
        )}

        <Select
          ref={currencyRef}
          id="wallet-currency"
          label="Currency"
          value={form.currency}
          onChange={setField('currency')}
          onBlur={handleBlur('currency')}
          error={fieldErrors.currency}
          required
          fullWidth
          disabled={isSubmitting}
        >
          {walletCurrencyOptions.map((currency) => (
            <option key={currency.value} value={currency.value}>
              {currency.label}
            </option>
          ))}
        </Select>

        <Input
          ref={amountRef}
          label={`Amount (${form.currency})`}
          type="text"
          inputMode="decimal"
          placeholder="0.00"
          value={form.amount}
          onChange={setField('amount')}
          onBlur={handleBlur('amount')}
          error={fieldErrors.amount}
          startAdornment={<span className="text-gray-500">{form.currency}</span>}
          fullWidth
          required
          disabled={isSubmitting}
        />

        <Input
          ref={noteRef}
          label="Note (optional)"
          type="text"
          placeholder="Purpose of this simulated entry"
          value={form.note}
          onChange={setField('note')}
          onBlur={handleBlur('note')}
          error={fieldErrors.note}
          fullWidth
          maxLength={255}
          disabled={isSubmitting}
        />

        {fieldErrors.idempotencyKey && (
          <FieldError id="wallet-idempotency-error">{fieldErrors.idempotencyKey}</FieldError>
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
