import React, { useEffect, useState } from 'react';
import { AlertCircle, Loader2, X } from 'lucide-react';
import { Button } from '../ui/Button';
import { Input } from '../ui/Input';
import { usersApi } from '../../api/users';
import { dealsApi } from '../../api/deals';
import { normalizeDeal, normalizeUser } from '../../utils/apiModels';
import {
  dealCurrencyOptions,
  dealErrorMessage,
  dealFieldErrors,
  dealRoleLabel,
} from '../../utils/deals';

const emptyForm = {
  counterpartId: '',
  title: '',
  description: '',
  proposedAmount: '',
  currency: 'USD',
  expectedCloseDate: '',
};

const withArticle = (label) => `${label === 'Investor' ? 'an' : 'a'} ${label.toLowerCase()}`;

export const CreateDealModal = ({ isOpen, userRole, onClose, onCreated }) => {
  const [counterparts, setCounterparts] = useState([]);
  const [isLoadingCounterparts, setIsLoadingCounterparts] = useState(false);
  const [counterpartsError, setCounterpartsError] = useState('');
  const [form, setForm] = useState(emptyForm);
  const [fieldErrors, setFieldErrors] = useState({});
  const [submitError, setSubmitError] = useState('');
  const [isSaving, setIsSaving] = useState(false);

  const counterpartRole = userRole === 'investor' ? 'entrepreneur' : 'investor';

  useEffect(() => {
    if (!isOpen) return undefined;

    let isActive = true;
    setIsLoadingCounterparts(true);
    setCounterpartsError('');
    setForm(emptyForm);
    setFieldErrors({});
    setSubmitError('');

    const request =
      userRole === 'investor'
        ? usersApi.entrepreneurs({ per_page: 50 })
        : usersApi.investors({ per_page: 50 });

    request
      .then((response) => {
        if (!isActive) return;
        setCounterparts((response.data || []).map(normalizeUser).filter(Boolean));
      })
      .catch((error) => {
        if (!isActive) return;
        setCounterpartsError(dealErrorMessage(error));
      })
      .finally(() => {
        if (isActive) setIsLoadingCounterparts(false);
      });

    return () => {
      isActive = false;
    };
  }, [isOpen, userRole]);

  if (!isOpen) return null;

  const update = (key, value) => {
    setForm((previous) => ({ ...previous, [key]: value }));
    setFieldErrors((previous) => ({ ...previous, [key]: undefined }));
  };

  const submit = async (event) => {
    event.preventDefault();
    setIsSaving(true);
    setSubmitError('');
    setFieldErrors({});

    try {
      const response = await dealsApi.create({
        counterpartId: form.counterpartId,
        title: form.title.trim(),
        description: form.description.trim() || null,
        proposedAmount: form.proposedAmount.trim(),
        currency: form.currency,
        expectedCloseDate: form.expectedCloseDate || null,
      });

      const created = normalizeDeal(response);
      setForm(emptyForm);
      onCreated?.(created);
    } catch (error) {
      setFieldErrors(dealFieldErrors(error));
      setSubmitError(dealErrorMessage(error));
    } finally {
      setIsSaving(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
      <div className="max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white shadow-2xl">
        <div className="flex items-center justify-between border-b border-gray-200 px-5 py-4">
          <div>
            <h3 className="text-lg font-semibold text-gray-900">New deal</h3>
            <p className="text-xs text-gray-500">
              Propose a deal with {withArticle(dealRoleLabel(counterpartRole))}.
            </p>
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

        <form onSubmit={submit} className="space-y-4 px-5 py-4">
          {submitError && (
            <div className="flex items-start gap-2 rounded-lg border border-error-500/40 bg-error-50 p-3 text-sm text-error-700">
              <AlertCircle size={16} className="mt-0.5 flex-shrink-0" />
              <span>{submitError}</span>
            </div>
          )}

          <div>
            <label className="mb-1 block text-sm font-medium text-gray-700">
              {dealRoleLabel(counterpartRole)}
            </label>
            <select
              value={form.counterpartId}
              onChange={(event) => update('counterpartId', event.target.value)}
              disabled={isLoadingCounterparts}
              className="block w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/50 disabled:bg-gray-50"
              required
            >
              <option value="">
                {isLoadingCounterparts ? 'Loading participants...' : 'Select a participant'}
              </option>
              {counterparts.map((user) => (
                <option key={user.id} value={user.id}>
                  {user.name}
                  {user.profile?.startupName ? ` - ${user.profile.startupName}` : ''}
                </option>
              ))}
            </select>
            {fieldErrors.counterpartId && (
              <p className="mt-1 text-sm text-error-500">{fieldErrors.counterpartId}</p>
            )}
            {counterpartsError && (
              <p className="mt-1 text-sm text-error-500">{counterpartsError}</p>
            )}
            {!isLoadingCounterparts && !counterpartsError && counterparts.length === 0 && (
              <p className="mt-1 text-sm text-gray-500">
                No eligible {dealRoleLabel(counterpartRole).toLowerCase()} accounts are available.
              </p>
            )}
          </div>

          <Input
            label="Deal title"
            value={form.title}
            onChange={(event) => update('title', event.target.value)}
            error={fieldErrors.title}
            placeholder="e.g. Series A growth round"
            maxLength={150}
            fullWidth
            required
          />

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div className="sm:col-span-2">
              <Input
                label="Proposed amount"
                value={form.proposedAmount}
                onChange={(event) => update('proposedAmount', event.target.value)}
                error={fieldErrors.proposedAmount}
                placeholder="1500000.00"
                inputMode="decimal"
                fullWidth
                required
              />
            </div>
            <div>
              <label className="mb-1 block text-sm font-medium text-gray-700">Currency</label>
              <select
                value={form.currency}
                onChange={(event) => update('currency', event.target.value)}
                className="block w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/50"
              >
                {dealCurrencyOptions.map((option) => (
                  <option key={option.value} value={option.value}>
                    {option.value}
                  </option>
                ))}
              </select>
              {fieldErrors.currency && (
                <p className="mt-1 text-sm text-error-500">{fieldErrors.currency}</p>
              )}
            </div>
          </div>

          <div>
            <label className="mb-1 block text-sm font-medium text-gray-700">
              Expected close date
            </label>
            <input
              type="date"
              value={form.expectedCloseDate}
              onChange={(event) => update('expectedCloseDate', event.target.value)}
              className="block w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/50"
            />
            {fieldErrors.expectedCloseDate && (
              <p className="mt-1 text-sm text-error-500">{fieldErrors.expectedCloseDate}</p>
            )}
          </div>

          <div>
            <label className="mb-1 block text-sm font-medium text-gray-700">
              Description <span className="font-normal text-gray-400">(optional)</span>
            </label>
            <textarea
              value={form.description}
              onChange={(event) => update('description', event.target.value)}
              rows={3}
              maxLength={5000}
              className="block w-full rounded-md border border-gray-300 px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/50"
              placeholder="Summarize the proposal and key terms."
            />
            {fieldErrors.description && (
              <p className="mt-1 text-sm text-error-500">{fieldErrors.description}</p>
            )}
          </div>

          <div className="flex items-center justify-end gap-2 border-t border-gray-200 pt-4">
            <Button type="button" variant="outline" onClick={onClose} disabled={isSaving}>
              Cancel
            </Button>
            <Button
              type="submit"
              isLoading={isSaving}
              disabled={isLoadingCounterparts || counterparts.length === 0}
              leftIcon={isLoadingCounterparts ? <Loader2 size={16} className="animate-spin" /> : null}
            >
              Create deal
            </Button>
          </div>
        </form>
      </div>
    </div>
  );
};
