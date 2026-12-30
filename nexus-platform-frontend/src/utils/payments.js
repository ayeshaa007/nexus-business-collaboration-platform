import { isPositiveMoney, normalizeFieldErrors } from './validation.js';

export const walletCurrencyOptions = [
  { value: 'USD', label: 'USD - US Dollar' },
  { value: 'EUR', label: 'EUR - Euro' },
  { value: 'GBP', label: 'GBP - British Pound' },
];

export const walletCurrencyLabel = (value) =>
  walletCurrencyOptions.find((currency) => currency.value === value)?.label || value || 'USD';

export const formatWalletMoney = (amount, currency = 'USD') => {
  if (amount === null || amount === undefined || amount === '') return '-';

  const numeric = Number(amount);

  if (!Number.isFinite(numeric)) return `${amount} ${currency}`;

  try {
    return new Intl.NumberFormat(undefined, {
      style: 'currency',
      currency,
      maximumFractionDigits: 2,
      minimumFractionDigits: 2,
    }).format(numeric);
  } catch {
    return `${numeric.toLocaleString()} ${currency}`;
  }
};

export const formatWalletDate = (value) => {
  if (!value) return '-';

  const date = new Date(value);

  if (Number.isNaN(date.getTime())) return '-';

  return date.toLocaleDateString(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  });
};

export const formatWalletDateTime = (value) => {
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

export const transactionTypeMeta = {
  deposit: { label: 'Simulated deposit', typeLabel: 'Deposit', variant: 'success' },
  withdrawal: { label: 'Simulated withdrawal', typeLabel: 'Withdrawal', variant: 'error' },
  escrow_reserve: { label: 'Escrow reservation', typeLabel: 'Escrow reserve', variant: 'warning' },
  escrow_release: { label: 'Escrow release', typeLabel: 'Escrow release', variant: 'primary' },
  escrow_refund: { label: 'Escrow refund', typeLabel: 'Escrow refund', variant: 'secondary' },
};

export const transactionTypeLabel = (value) =>
  transactionTypeMeta[value]?.typeLabel || value || 'Transaction';

export const transactionTypeVariant = (value) =>
  transactionTypeMeta[value]?.variant || 'gray';

export const isTransactionCredit = (value) =>
  ['deposit', 'escrow_release', 'escrow_refund'].includes(value);

export const escrowStatusMeta = {
  pending: { label: 'Pending funding', variant: 'warning' },
  funded: { label: 'Funded', variant: 'primary' },
  release_requested: { label: 'Release requested', variant: 'accent' },
  released: { label: 'Released', variant: 'success' },
  refunded: { label: 'Refunded', variant: 'secondary' },
  cancelled: { label: 'Cancelled', variant: 'gray' },
};

export const escrowStatusLabel = (value) =>
  escrowStatusMeta[value]?.label || value || 'Unknown';

export const escrowStatusVariant = (value) =>
  escrowStatusMeta[value]?.variant || 'gray';

export const escrowRoleLabel = (role) => {
  if (role === 'funder') return 'Funder';
  if (role === 'beneficiary') return 'Beneficiary';
  return 'Participant';
};

export const paymentErrorMessage = (error) => {
  if (!error) return 'Something went wrong. Please try again.';

  if (error.status === 0) {
    return 'Unable to reach the server. Please check your connection and try again.';
  }

  if (error.status === 401 || error.status === 419) {
    return 'Your session has expired. Please sign in again.';
  }

  if (error.status === 403) {
    return 'You are not authorized to perform this simulated financial action.';
  }

  if (error.status === 409) {
    return 'This request was already processed with a different amount. Refresh and try again.';
  }

  return error.message || 'Unable to complete the request. Please try again.';
};

export const paymentFieldErrors = (error) => normalizeFieldErrors(error);

export const validateWalletEntryForm = ({ amount = '', currency = '', note = '' } = {}) => {
  const errors = {};

  if (!String(amount).trim()) {
    errors.amount = 'Enter an amount.';
  } else if (!isPositiveMoney(amount)) {
    errors.amount =
      'Enter an amount greater than 0 with up to 2 decimal places.';
  }

  if (!['USD', 'EUR', 'GBP'].includes(currency)) {
    errors.currency = 'Select USD, EUR or GBP.';
  }

  if (String(note).length > 255) {
    errors.note = 'The note must not exceed 255 characters.';
  }

  return errors;
};

export const validateEscrowForm = ({ dealId = '', amount = '', currency = '' } = {}) => {
  const errors = {};

  if (!String(dealId).trim()) {
    errors.deal = 'Select an accepted deal to create an escrow.';
  }

  if (String(amount).trim() && !isPositiveMoney(amount)) {
    errors.amount =
      'Enter an amount greater than 0 with up to 2 decimal places.';
  }

  if (!['USD', 'EUR', 'GBP'].includes(currency)) {
    errors.currency = 'Select USD, EUR or GBP.';
  }

  return errors;
};

export const makeIdempotencyKey = () => {
  if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
    return crypto.randomUUID();
  }

  return `sim-${Date.now()}-${Math.random().toString(36).slice(2, 12)}`;
};

export const parseMinorUnits = (value) => {
  if (typeof value !== 'string') return null;

  const trimmed = value.trim();
  const match = /^(\d{1,12})(?:\.(\d{1,2}))?$/.exec(trimmed);

  if (!match) return null;

  return Number(match[1]) * 100 + Number((match[2] || '').padEnd(2, '0'));
};

export const isPartialEscrowAmount = (escrowAmount, dealAmount) => {
  const escrowMinor = parseMinorUnits(String(escrowAmount ?? ''));
  const dealMinor = parseMinorUnits(String(dealAmount ?? ''));

  return (
    escrowMinor !== null &&
    dealMinor !== null &&
    escrowMinor > 0 &&
    escrowMinor < dealMinor
  );
};

export const escrowFlowSteps = (escrow) => {
  if (!escrow) return [];

  const status = escrow.status;
  const funded = ['funded', 'release_requested', 'released', 'refunded'].includes(status);
  const requested = ['release_requested', 'released'].includes(status);
  const released = status === 'released';
  const refunded = status === 'refunded';
  const cancelled = status === 'cancelled';

  if (refunded) {
    return [
      { step: 'accepted', label: 'Deal accepted', completed: true },
      { step: 'funded', label: 'Escrow funded', completed: true },
      { step: 'refunded', label: 'Escrow refunded to funder', completed: true },
    ];
  }

  if (cancelled) {
    return [
      { step: 'accepted', label: 'Deal accepted', completed: true },
      { step: 'cancelled', label: 'Escrow cancelled before funding', completed: true },
    ];
  }

  return [
    { step: 'accepted', label: 'Deal accepted', completed: true },
    { step: 'funded', label: 'Funds reserved in simulated escrow', completed: funded },
    { step: 'requested', label: 'Beneficiary requests release', completed: requested },
    { step: 'released', label: 'Funder approves simulated release', completed: released },
  ];
};
