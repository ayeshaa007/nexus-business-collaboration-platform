import { isBlank, isValidEmail } from './validation.js';

/**
 * These requirements mirror the backend RegisterRequest and
 * ResetPasswordRequest rules: `required|string|min:8|confirmed`.
 * Keep them synchronized when Laravel validation changes.
 */
export const PASSWORD_MIN_LENGTH = 8;

export const PASSWORD_REQUIREMENTS = [
  {
    key: 'minLength',
    label: `At least ${PASSWORD_MIN_LENGTH} characters`,
    test: (password) => Array.from(String(password ?? '')).length >= PASSWORD_MIN_LENGTH,
  },
  {
    key: 'confirmation',
    label: 'Passwords match',
    test: (password, confirmation) =>
      String(password ?? '').length > 0 && String(password) === String(confirmation ?? ''),
  },
];

export const getPasswordRequirements = (password = '', confirmation = '') =>
  PASSWORD_REQUIREMENTS.map((requirement) => ({
    key: requirement.key,
    label: requirement.label,
    met: Boolean(requirement.test(password, confirmation)),
  }));

export const validateRequired = (value, label) =>
  isBlank(value) ? `${label} is required.` : '';

export const validateEmail = (value, label = 'Email address') => {
  if (isBlank(value)) return `${label} is required.`;
  if (!isValidEmail(value)) return 'Enter a valid email address.';

  return '';
};

export const validateName = (value, label = 'Full name') => {
  if (isBlank(value)) return `${label} is required.`;
  if (String(value).trim().length > 255) return `${label} must not exceed 255 characters.`;

  return '';
};

export const validatePassword = (password) => {
  if (!password) return 'Password is required.';

  if (Array.from(String(password)).length < PASSWORD_MIN_LENGTH) {
    return `Password must be at least ${PASSWORD_MIN_LENGTH} characters.`;
  }

  return '';
};

export const validatePasswordConfirmation = (password, confirmation) => {
  if (!confirmation) return 'Please confirm your password.';
  if (String(password) !== String(confirmation)) return 'Passwords do not match.';

  return '';
};

export const validateLoginForm = ({ email = '', password = '' } = {}) => {
  const errors = {};

  const emailError = validateEmail(email);
  if (emailError) errors.email = emailError;

  const passwordError = validateRequired(password, 'Password');
  if (passwordError) errors.password = passwordError;

  return errors;
};

export const validateLoginField = (field, values) => validateLoginForm(values)[field] || '';

export const validateRegistrationForm = ({
  name = '',
  email = '',
  password = '',
  passwordConfirmation = '',
  role = '',
  termsAccepted = false,
} = {}) => {
  const errors = {};

  const nameError = validateName(name);
  if (nameError) errors.name = nameError;

  const emailError = validateEmail(email);
  if (emailError) errors.email = emailError;

  const passwordError = validatePassword(password);
  if (passwordError) errors.password = passwordError;

  const confirmationError = validatePasswordConfirmation(password, passwordConfirmation);
  if (confirmationError) errors.passwordConfirmation = confirmationError;

  if (isBlank(role)) errors.role = 'Select an account type.';

  if (!termsAccepted) {
    errors.terms = 'You must agree to the Terms of Service and Privacy Policy.';
  }

  return errors;
};

export const validateRegistrationField = (field, values) => {
  const errors = validateRegistrationForm(values);

  return errors[field] || '';
};

export const validateForgotPasswordForm = ({ email = '' } = {}) => {
  const emailError = validateEmail(email);

  return emailError ? { email: emailError } : {};
};

export const validateResetPasswordForm = ({
  password = '',
  passwordConfirmation = '',
} = {}) => {
  const errors = {};

  const passwordError = validatePassword(password);
  if (passwordError) errors.password = passwordError;

  const confirmationError = validatePasswordConfirmation(password, passwordConfirmation);
  if (confirmationError) errors.passwordConfirmation = confirmationError;

  return errors;
};

export const validateResetPasswordField = (field, values) => {
  const errors = validateResetPasswordForm(values);

  return errors[field] || '';
};
