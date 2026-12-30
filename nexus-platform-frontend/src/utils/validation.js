export const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
export const MONEY_PATTERN = /^\d{1,12}(?:\.\d{1,2})?$/;

export const isBlank = (value) => value === null || value === undefined || String(value).trim() === '';

export const isValidEmail = (value) => EMAIL_PATTERN.test(String(value ?? '').trim());

export const isMoneyValue = (value) => MONEY_PATTERN.test(String(value ?? '').trim());

export const isPositiveMoney = (value) => {
  if (!isMoneyValue(value)) return false;

  const amount = Number(String(value).trim());

  return Number.isFinite(amount) && amount > 0;
};

export const asFieldMessage = (messages) => {
  if (Array.isArray(messages)) {
    return typeof messages[0] === 'string' ? messages[0] : '';
  }

  return typeof messages === 'string' ? messages : '';
};

/**
 * Convert Laravel's `errors` map into the first message for each field.
 * Nested keys such as `participantIds.0` collapse to their base field unless
 * an explicit alias is supplied.
 */
export const normalizeFieldErrors = (error, aliases = {}) => {
  const source = error?.errors || {};
  const normalized = {};

  Object.entries(source).forEach(([field, messages]) => {
    const message = asFieldMessage(messages);

    if (!message) return;

    const baseField = field.split('.')[0];
    const key = aliases[field] || aliases[baseField] || baseField;

    if (!normalized[key]) {
      normalized[key] = message;
    }
  });

  return normalized;
};

export const hasFieldErrors = (errors) =>
  Boolean(errors && Object.keys(errors).length > 0);

export const firstFieldError = (error) => {
  const errors = normalizeFieldErrors(error);

  return Object.values(errors)[0] || '';
};

/**
 * Message for ordinary authenticated API actions. Network failures are kept
 * distinct from server validation/authorization messages.
 */
export const apiErrorMessage = (error, fallback = 'Something went wrong. Please try again.') => {
  if (!error) return fallback;

  if (error.status === 0) {
    return 'Unable to reach the server. Please check your connection and try again.';
  }

  if (error.status === 401 || error.status === 419) {
    return 'Your session has expired. Please sign in again.';
  }

  return error.message || fallback;
};

/**
 * Message for public auth forms. Unlike authenticated actions, a 401/422
 * response here is a form-level auth failure, so the backend's useful message
 * is preserved. Network failures are still clearly separated.
 */
export const authErrorMessage = (error, fallback = 'Unable to complete the request. Please try again.') => {
  if (!error) return fallback;

  if (error.status === 0) {
    return 'Unable to reach the server. Please check your connection and try again.';
  }

  if (error.status === 429) {
    return error.message || 'Too many attempts. Please wait a moment and try again.';
  }

  return error.message || fallback;
};

export const validateProfileForm = ({ name = '', bio = '', location = '' } = {}) => {
  const errors = {};

  if (isBlank(name)) {
    errors.name = 'Full name is required.';
  } else if (String(name).trim().length > 255) {
    errors.name = 'Full name must not exceed 255 characters.';
  }

  if (String(bio).length > 2000) {
    errors.bio = 'Bio must not exceed 2000 characters.';
  }

  if (String(location).length > 255) {
    errors.location = 'Location must not exceed 255 characters.';
  }

  return errors;
};

export const validateCollaborationRequestForm = ({ message = '' } = {}) => {
  const errors = {};

  if (String(message).length > 2000) {
    errors.message = 'The message must not exceed 2000 characters.';
  }

  return errors;
};

export const validateMessageForm = ({ body = '' } = {}) => {
  const errors = {};
  const trimmed = String(body).trim();

  if (!trimmed) {
    errors.body = 'Enter a message.';
  } else if (trimmed.length > 5000) {
    errors.body = 'Messages must not exceed 5000 characters.';
  }

  return errors;
};

export const normalizeDecimalInput = (value) => String(value ?? '').trim();

export const parseCommaSeparatedList = (value) =>
  String(value ?? '')
    .split(',')
    .map((item) => item.trim())
    .filter(Boolean);

export const formatCommaSeparatedList = (value) =>
  Array.isArray(value) ? value.join(', ') : '';
