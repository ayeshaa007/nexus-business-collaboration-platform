import { isPositiveMoney, normalizeFieldErrors } from './validation.js';

export const dealStatuses = [
  { value: 'proposed', label: 'Proposed', variant: 'gray' },
  { value: 'under_discussion', label: 'Under Discussion', variant: 'primary' },
  { value: 'due_diligence', label: 'Due Diligence', variant: 'secondary' },
  { value: 'negotiation', label: 'Negotiation', variant: 'accent' },
  { value: 'accepted', label: 'Accepted', variant: 'success' },
  { value: 'rejected', label: 'Rejected', variant: 'error' },
  { value: 'closed', label: 'Closed', variant: 'gray' },
];

export const dealStatusByValue = Object.fromEntries(
  dealStatuses.map((status) => [status.value, status]),
);

export const dealCurrencyOptions = [
  { value: 'USD', label: 'USD - US Dollar' },
  { value: 'EUR', label: 'EUR - Euro' },
  { value: 'GBP', label: 'GBP - British Pound' },
];

export const dealStatusLabel = (value) => dealStatusByValue[value]?.label || value || 'Unknown';

export const dealFinancialTermsLocked = (deal) =>
  Boolean(deal?.financialTermsLocked) || deal?.status === 'accepted';

export const dealAmountLabel = (deal) =>
  ['accepted', 'closed'].includes(deal?.status) ? 'Accepted amount' : 'Proposed amount';

export const dealStatusVariant = (value) => dealStatusByValue[value]?.variant || 'gray';

export const dealRoleLabel = (role) => {
  if (role === 'entrepreneur') return 'Entrepreneur';
  if (role === 'investor') return 'Investor';
  return 'Counterpart';
};

export const formatDealMoney = (amount, currency = 'USD') => {
  if (amount === null || amount === undefined || amount === '') return '-';

  const numeric = Number(amount);

  if (!Number.isFinite(numeric)) return `${amount} ${currency}`;

  try {
    return new Intl.NumberFormat(undefined, {
      style: 'currency',
      currency,
      maximumFractionDigits: 2,
    }).format(numeric);
  } catch {
    return `${numeric.toLocaleString()} ${currency}`;
  }
};

export const formatDealDate = (value) => {
  if (!value) return '-';

  const date = new Date(value);

  if (Number.isNaN(date.getTime())) return '-';

  return date.toLocaleDateString(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  });
};

export const formatDealDateTime = (value) => {
  if (!value) return '-';

  const date = new Date(value);

  if (Number.isNaN(date.getTime())) return '-';

  return date.toLocaleString(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
  });
};

export const dealErrorMessage = (error) => {
  if (!error) return 'Something went wrong. Please try again.';

  if (error.status === 0) {
    return 'Unable to reach the server. Please check your connection and try again.';
  }

  if (error.status === 401 || error.status === 419) {
    return 'Your session has expired. Please sign in again.';
  }

  if (error.status === 403) {
    return 'You are not authorized to perform this action.';
  }

  return error.message || 'Unable to complete the request. Please try again.';
};

export const dealFieldErrors = (error) => normalizeFieldErrors(error);

export const validateDealForm = ({
  counterpartId = '',
  title = '',
  proposedAmount = '',
  currency = '',
  description = '',
  expectedCloseDate = '',
} = {}, { requireCounterpart = false, requireFutureCloseDate = true } = {}) => {
  const errors = {};

  if (requireCounterpart && !String(counterpartId).trim()) {
    errors.counterpartId = 'Select a participant.';
  }

  if (!String(title).trim()) {
    errors.title = 'A deal title is required.';
  } else if (String(title).trim().length > 150) {
    errors.title = 'The deal title must not exceed 150 characters.';
  }

  if (!isPositiveMoney(proposedAmount)) {
    errors.proposedAmount =
      'Enter an amount greater than 0 with up to 2 decimal places.';
  }

  if (!['USD', 'EUR', 'GBP'].includes(currency)) {
    errors.currency = 'Select USD, EUR or GBP.';
  }

  if (String(description).length > 5000) {
    errors.description = 'The description must not exceed 5000 characters.';
  }

  if (expectedCloseDate) {
    const date = new Date(`${expectedCloseDate}T00:00:00`);
    if (Number.isNaN(date.getTime())) {
      errors.expectedCloseDate = 'Enter a valid expected close date.';
    } else if (requireFutureCloseDate) {
      const today = new Date();
      today.setHours(0, 0, 0, 0);
      if (date < today) {
        errors.expectedCloseDate = 'The expected close date cannot be in the past.';
      }
    }
  }

  return errors;
};

export const transitionButtonVariant = (status) => {
  if (status === 'accepted') return 'success';
  if (status === 'rejected') return 'error';
  if (status === 'closed') return 'secondary';
  return 'outline';
};

export const transitionLabel = (status) => {
  if (status === 'accepted') return 'Accept deal';
  if (status === 'rejected') return 'Reject deal';
  if (status === 'closed') return 'Close deal';
  return `Move to ${dealStatusLabel(status)}`;
};

const detailFieldLabels = {
  title: 'title',
  description: 'description',
  proposed_amount_minor: 'proposed amount',
  proposedAmount: 'proposed amount',
  currency: 'currency',
  expected_close_date: 'expected close date',
  expectedCloseDate: 'expected close date',
};

export const activityDescription = (activity) => {
  if (!activity) return '';

  const action = activity.action;
  const oldStatus = activity.oldValues?.status;
  const newStatus = activity.newValues?.status;

  if (action === 'created') {
    return 'Deal created';
  }

  if (action === 'document_linked' || action === 'document_unlinked') {
    const documentName = activity.metadata?.documentName;

    if (documentName) {
      return `${action === 'document_linked' ? 'Linked' : 'Unlinked'} "${documentName}"`;
    }
  }

  if (oldStatus || newStatus) {
    return `${dealStatusLabel(oldStatus)} to ${dealStatusLabel(newStatus)}`;
  }

  const changed = Object.keys(activity.newValues || {}).map(
    (field) => detailFieldLabels[field] || field,
  );

  if (changed.length > 0) {
    return `Updated ${changed.join(', ')}`;
  }

  if (activity.metadata?.documentName) {
    return activity.metadata.documentName;
  }

  return activity.actionLabel || action || 'Deal activity';
};
