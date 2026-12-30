import React, { useEffect, useRef, useState } from 'react';
import { Loader2, X } from 'lucide-react';
import { Button } from '../ui/Button';
import { Input } from '../ui/Input';
import { Select } from '../ui/Select';
import { Textarea } from '../ui/Textarea';
import { FormAlert } from '../ui/FormAlert';
import { usersApi } from '../../api/users';
import { dealsApi } from '../../api/deals';
import { normalizeDeal, normalizeUser } from '../../utils/apiModels';
import {
  dealCurrencyOptions,
  dealErrorMessage,
  dealFieldErrors,
  dealRoleLabel,
  validateDealForm,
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

  const counterpartRef = useRef(null);
  const titleRef = useRef(null);
  const amountRef = useRef(null);
  const descriptionRef = useRef(null);
  const dateRef = useRef(null);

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
    setSubmitError('');
  };

  const handleBlur = (field) => () => {
    const message =
      validateDealForm(form, { requireCounterpart: true })[field] || '';
    setFieldErrors((previous) => ({ ...previous, [field]: message || undefined }));
  };

  const submit = async (event) => {
    event.preventDefault();
    setSubmitError('');

    const validationErrors = validateDealForm(form, { requireCounterpart: true });
    setFieldErrors(validationErrors);

    if (Object.keys(validationErrors).length > 0) {
      const focusOrder = [
        ['counterpartId', counterpartRef],
        ['title', titleRef],
        ['proposedAmount', amountRef],
        ['expectedCloseDate', dateRef],
        ['description', descriptionRef],
      ];
      const firstInvalid = focusOrder.find(([field]) => validationErrors[field]);
      firstInvalid?.[1].current?.focus();
      return;
    }

    setIsSaving(true);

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
      const nextFieldErrors = dealFieldErrors(error);
      setFieldErrors(nextFieldErrors);
      if (Object.keys(nextFieldErrors).length === 0) {
        setSubmitError(dealErrorMessage(error));
      }
    } finally {
      setIsSaving(false);
    }
  };

  const today = new Date().toISOString().slice(0, 10);
  const counterpartLabel = dealRoleLabel(counterpartRole);

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
      <div className="max-h-[92vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white shadow-2xl">
        <div className="flex items-center justify-between border-b border-gray-200 px-5 py-4">
          <div>
            <h3 className="text-lg font-semibold text-gray-900">New deal</h3>
            <p className="text-xs text-gray-500">
              Propose a deal with {withArticle(counterpartLabel)}.
            </p>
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

        <form onSubmit={submit} className="space-y-4 px-5 py-4" noValidate>
          {submitError && <FormAlert>{submitError}</FormAlert>}

          <Select
            ref={counterpartRef}
            label={counterpartLabel}
            value={form.counterpartId}
            onChange={(event) => update('counterpartId', event.target.value)}
            onBlur={handleBlur('counterpartId')}
            disabled={isLoadingCounterparts}
            error={fieldErrors.counterpartId || counterpartsError || undefined}
            helperText={
              !isLoadingCounterparts &&
              !counterpartsError &&
              counterparts.length === 0
                ? `No eligible ${counterpartLabel.toLowerCase()} accounts are available.`
                : undefined
            }
            required
            fullWidth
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
          </Select>

          <Input
            ref={titleRef}
            label="Deal title"
            value={form.title}
            onChange={(event) => update('title', event.target.value)}
            onBlur={handleBlur('title')}
            error={fieldErrors.title}
            placeholder="e.g. Series A growth round"
            maxLength={150}
            fullWidth
            required
            disabled={isSaving}
          />

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div className="sm:col-span-2">
              <Input
                ref={amountRef}
                label="Proposed amount"
                value={form.proposedAmount}
                onChange={(event) => update('proposedAmount', event.target.value)}
                onBlur={handleBlur('proposedAmount')}
                error={fieldErrors.proposedAmount}
                placeholder="1500000.00"
                inputMode="decimal"
                fullWidth
                required
                disabled={isSaving}
              />
            </div>
            <Select
              label="Currency"
              value={form.currency}
              onChange={(event) => update('currency', event.target.value)}
              onBlur={handleBlur('currency')}
              error={fieldErrors.currency}
              fullWidth
              disabled={isSaving}
            >
              {dealCurrencyOptions.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.value}
                </option>
              ))}
            </Select>
          </div>

          <Input
            ref={dateRef}
            label="Expected close date"
            type="date"
            value={form.expectedCloseDate}
            onChange={(event) => update('expectedCloseDate', event.target.value)}
            onBlur={handleBlur('expectedCloseDate')}
            error={fieldErrors.expectedCloseDate}
            min={today}
            fullWidth
            disabled={isSaving}
          />

          <Textarea
            ref={descriptionRef}
            label="Description (optional)"
            value={form.description}
            onChange={(event) => update('description', event.target.value)}
            onBlur={handleBlur('description')}
            error={fieldErrors.description}
            rows={3}
            maxLength={5000}
            placeholder="Summarize the proposal and key terms."
            fullWidth
            disabled={isSaving}
          />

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
