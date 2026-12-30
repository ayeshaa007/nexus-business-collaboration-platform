import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

import {
  EMAIL_PATTERN,
  MONEY_PATTERN,
  isBlank,
  isValidEmail,
  isMoneyValue,
  isPositiveMoney,
  asFieldMessage,
  normalizeFieldErrors,
  hasFieldErrors,
  firstFieldError,
  apiErrorMessage,
  authErrorMessage,
  validateProfileForm,
  validateCollaborationRequestForm,
  validateMessageForm,
  parseCommaSeparatedList,
  formatCommaSeparatedList,
} from '../src/utils/validation.js';
import {
  PASSWORD_MIN_LENGTH,
  PASSWORD_REQUIREMENTS,
  getPasswordRequirements,
  validateRequired,
  validateEmail,
  validateName,
  validatePassword,
  validatePasswordConfirmation,
  validateLoginForm,
  validateLoginField,
  validateRegistrationForm,
  validateRegistrationField,
  validateForgotPasswordForm,
  validateResetPasswordForm,
  validateResetPasswordField,
} from '../src/utils/authValidation.js';
import {
  dealErrorMessage,
  dealFieldErrors,
  validateDealForm,
} from '../src/utils/deals.js';
import {
  paymentErrorMessage,
  paymentFieldErrors,
  validateWalletEntryForm,
  validateEscrowForm,
} from '../src/utils/payments.js';
import {
  meetingErrorMessage,
  meetingFieldErrors,
  validateMeetingForm,
} from '../src/utils/meetings.js';
import {
  MAX_DOCUMENT_SIZE_BYTES,
  validateDocumentFile,
  validateDocumentUploadForm,
  validateShareForm,
  documentFieldErrors,
  documentErrorMessage,
} from '../src/utils/documents.js';

const read = (relativePath) =>
  readFileSync(new URL(`../src/${relativePath}`, import.meta.url), 'utf8');

const readBackend = (relativePath) =>
  readFileSync(new URL(`../../nexus-platform-api/${relativePath}`, import.meta.url), 'utf8');

const NETWORK_MESSAGE =
  'Unable to reach the server. Please check your connection and try again.';

test('shared validation primitives identify blank, email, and money values', () => {
  assert.equal(isBlank(''), true);
  assert.equal(isBlank('   '), true);
  assert.equal(isBlank(null), true);
  assert.equal(isBlank(undefined), true);
  assert.equal(isBlank('x'), false);
  assert.equal(isBlank(0), false);

  assert.equal(EMAIL_PATTERN.test('person@example.com'), true);
  assert.equal(isValidEmail('person@example.com'), true);
  assert.equal(isValidEmail(' person@example.com '), true);
  assert.equal(isValidEmail('not-an-email'), false);
  assert.equal(isValidEmail('person@example'), false);
  assert.equal(isValidEmail(''), false);

  assert.equal(MONEY_PATTERN.test('100'), true);
  assert.equal(MONEY_PATTERN.test('100.5'), true);
  assert.equal(MONEY_PATTERN.test('100.55'), true);
  assert.equal(MONEY_PATTERN.test('100.555'), false);
  assert.equal(MONEY_PATTERN.test('-1'), false);
  assert.equal(MONEY_PATTERN.test('1,000.00'), false);
  assert.equal(MONEY_PATTERN.test('123456789012'), true);
  assert.equal(MONEY_PATTERN.test('1234567890123'), false);

  assert.equal(isMoneyValue('42.00'), true);
  assert.equal(isPositiveMoney('0'), false);
  assert.equal(isPositiveMoney('0.00'), false);
  assert.equal(isPositiveMoney('0.01'), true);
  assert.equal(isPositiveMoney('10.123'), false);
  assert.equal(isPositiveMoney(''), false);
  assert.equal(isPositiveMoney('abc'), false);

  assert.deepEqual(parseCommaSeparatedList(' fintech, saas ,, ai '), ['fintech', 'saas', 'ai']);
  assert.equal(formatCommaSeparatedList(['fintech', 'saas']), 'fintech, saas');
  assert.equal(formatCommaSeparatedList(null), '');
});

test('normalizeFieldErrors maps Laravel 422 payloads to first field messages', () => {
  assert.equal(asFieldMessage(['first message', 'second']), 'first message');
  assert.equal(asFieldMessage('single message'), 'single message');
  assert.equal(asFieldMessage([]), '');
  assert.equal(asFieldMessage(undefined), '');

  const payload = {
    status: 422,
    errors: {
      email: ['The email has already been taken.', 'The email must be valid.'],
      participantIds: ['Select at least one participant.'],
      'participantIds.0': ['The selected participant is invalid.'],
      document_id: ['The document id field is required.'],
      ignored: [],
      status: 'The selected status is invalid.',
    },
  };

  assert.deepEqual(normalizeFieldErrors(payload), {
    email: 'The email has already been taken.',
    participantIds: 'Select at least one participant.',
    document_id: 'The document id field is required.',
    status: 'The selected status is invalid.',
  });

  assert.deepEqual(normalizeFieldErrors(payload, { document_id: 'documentId' }), {
    email: 'The email has already been taken.',
    participantIds: 'Select at least one participant.',
    documentId: 'The document id field is required.',
    status: 'The selected status is invalid.',
  });

  assert.deepEqual(
    normalizeFieldErrors({ errors: { 'participantIds.1': ['Bad participant.'] } }),
    { participantIds: 'Bad participant.' },
  );

  assert.deepEqual(normalizeFieldErrors(null), {});
  assert.deepEqual(normalizeFieldErrors({}), {});
  assert.equal(hasFieldErrors({}), false);
  assert.equal(hasFieldErrors({ email: 'Required' }), true);
  assert.equal(firstFieldError(payload), 'The email has already been taken.');
  assert.equal(firstFieldError(null), '');
});

test('apiErrorMessage distinguishes network, session, and backend errors', () => {
  assert.equal(apiErrorMessage({ status: 0 }), NETWORK_MESSAGE);
  assert.match(apiErrorMessage({ status: 401, message: 'Unauthenticated.' }), /session has expired/i);
  assert.match(apiErrorMessage({ status: 419 }), /session has expired/i);
  assert.equal(apiErrorMessage({ status: 422, message: 'The given data was invalid.' }), 'The given data was invalid.');
  assert.equal(apiErrorMessage({ status: 403, message: 'You may not update this deal.' }), 'You may not update this deal.');
  assert.equal(apiErrorMessage(null, 'Custom fallback.'), 'Custom fallback.');
  assert.equal(apiErrorMessage({ status: 500, message: '' }, 'Custom fallback.'), 'Custom fallback.');
});

test('authErrorMessage preserves useful backend auth messages and separates network failures', () => {
  assert.equal(authErrorMessage({ status: 0 }), NETWORK_MESSAGE);
  assert.equal(
    authErrorMessage({ status: 422, message: 'The provided credentials are incorrect.' }),
    'The provided credentials are incorrect.',
  );
  assert.equal(
    authErrorMessage({ status: 422 }),
    'Unable to complete the request. Please try again.',
  );
  assert.equal(
    authErrorMessage({ status: 429, message: 'Too many attempts. Please try again in 60 seconds.' }),
    'Too many attempts. Please try again in 60 seconds.',
  );
  assert.equal(
    authErrorMessage({ status: 429 }),
    'Too many attempts. Please wait a moment and try again.',
  );
  assert.equal(authErrorMessage(null, 'Auth fallback.'), 'Auth fallback.');
  assert.equal(authErrorMessage({ status: 500, message: 'Server error' }), 'Server error');
});

test('password guidance mirrors the Laravel RegisterRequest and ResetPasswordRequest rules', () => {
  const registerRequest = readBackend('app/Http/Requests/Auth/RegisterRequest.php');
  const resetRequest = readBackend('app/Http/Requests/Auth/ResetPasswordRequest.php');

  for (const source of [registerRequest, resetRequest]) {
    const rule = source.match(/['"]password['"]\s*=>\s*\[([^\]]+)\]/);
    assert.ok(rule, 'password validation rule must exist in the backend FormRequest');
    assert.match(rule[1], /['"]required['"]/);
    assert.match(rule[1], /['"]string['"]/);
    assert.match(rule[1], /['"]min:8['"]/);
    assert.match(rule[1], /['"]confirmed['"]/);
    assert.doesNotMatch(rule[1], /min:12|mixed|regex|uppercase|lowercase|numbers|symbols/i);
  }

  assert.equal(PASSWORD_MIN_LENGTH, 8);
  assert.deepEqual(
    PASSWORD_REQUIREMENTS.map((requirement) => requirement.key),
    ['minLength', 'confirmation'],
  );
  assert.deepEqual(
    getPasswordRequirements('abcdefgh', 'abcdefgh'),
    [
      { key: 'minLength', label: 'At least 8 characters', met: true },
      { key: 'confirmation', label: 'Passwords match', met: true },
    ],
  );

  // Only length and confirmation are required: lowercase-only passwords pass.
  assert.equal(getPasswordRequirements('abcdefgh', 'abcdefgh')[0].met, true);
  assert.equal(getPasswordRequirements('abcdefg', 'abcdefg')[0].met, false);
  assert.equal(getPasswordRequirements('abcdefgh', '')[1].met, false);
  assert.equal(getPasswordRequirements('', '')[0].met, false);

  const passwordRequirementsComponent = read('components/auth/PasswordRequirements.jsx');
  const passwordStrengthMeter = read('components/security/PasswordStrengthMeter.jsx');

  assert.match(passwordRequirementsComponent, /getPasswordRequirements/);
  assert.match(passwordRequirementsComponent, /aria-live="polite"/);
  assert.match(passwordRequirementsComponent, /sr-only/);
  assert.match(passwordRequirementsComponent, /requirement\.label/);
  assert.doesNotMatch(passwordRequirementsComponent, /uppercase|lowercase|special character|one number|12\+/i);
  assert.match(passwordStrengthMeter, /<PasswordRequirements/);
  assert.doesNotMatch(passwordStrengthMeter, /uppercase|lowercase|special character|one number|12\+/i);
});

test('login validation requires email and password and validates email format', () => {
  assert.deepEqual(validateLoginForm(), {
    email: 'Email address is required.',
    password: 'Password is required.',
  });
  assert.deepEqual(validateLoginForm({ email: 'not-an-email', password: 'secret' }), {
    email: 'Enter a valid email address.',
  });
  assert.deepEqual(validateLoginForm({ email: 'person@example.com', password: 'secret' }), {});
  assert.equal(validateLoginField('email', { email: '', password: '' }), 'Email address is required.');
  assert.equal(validateLoginField('password', { email: '', password: '' }), 'Password is required.');
  assert.equal(validateLoginField('email', { email: 'bad', password: 'x' }), 'Enter a valid email address.');
});

test('registration validation covers name, email, password, confirmation, role, and terms', () => {
  assert.deepEqual(validateRegistrationForm(), {
    name: 'Full name is required.',
    email: 'Email address is required.',
    password: 'Password is required.',
    passwordConfirmation: 'Please confirm your password.',
    role: 'Select an account type.',
    terms: 'You must agree to the Terms of Service and Privacy Policy.',
  });

  const valid = {
    name: 'Ada Lovelace',
    email: 'ada@example.com',
    password: 'abcdefgh',
    passwordConfirmation: 'abcdefgh',
    role: 'entrepreneur',
    termsAccepted: true,
  };

  assert.deepEqual(validateRegistrationForm(valid), {});
  assert.deepEqual(validateRegistrationForm({ ...valid, name: '   ' }), {
    name: 'Full name is required.',
  });
  assert.deepEqual(validateRegistrationForm({ ...valid, name: 'a'.repeat(256) }), {
    name: 'Full name must not exceed 255 characters.',
  });
  assert.deepEqual(validateRegistrationForm({ ...valid, email: 'ada@' }), {
    email: 'Enter a valid email address.',
  });
  assert.deepEqual(validateRegistrationForm({ ...valid, password: 'abcdefg' }), {
    password: 'Password must be at least 8 characters.',
    passwordConfirmation: 'Passwords do not match.',
  });
  assert.deepEqual(validateRegistrationForm({ ...valid, passwordConfirmation: 'abcdefgi' }), {
    passwordConfirmation: 'Passwords do not match.',
  });
  assert.deepEqual(validateRegistrationForm({ ...valid, role: '' }), {
    role: 'Select an account type.',
  });
  assert.deepEqual(validateRegistrationForm({ ...valid, termsAccepted: false }), {
    terms: 'You must agree to the Terms of Service and Privacy Policy.',
  });
  assert.equal(validateRegistrationField('email', valid), '');
  assert.equal(validateRegistrationField('email', { ...valid, email: '' }), 'Email address is required.');
});

test('forgot and reset password validation match backend requirements', () => {
  assert.deepEqual(validateForgotPasswordForm(), { email: 'Email address is required.' });
  assert.deepEqual(validateForgotPasswordForm({ email: 'bad' }), {
    email: 'Enter a valid email address.',
  });
  assert.deepEqual(validateForgotPasswordForm({ email: 'person@example.com' }), {});

  assert.deepEqual(validateResetPasswordForm(), {
    password: 'Password is required.',
    passwordConfirmation: 'Please confirm your password.',
  });
  assert.deepEqual(validateResetPasswordForm({ password: '1234567', passwordConfirmation: '1234567' }), {
    password: 'Password must be at least 8 characters.',
  });
  assert.deepEqual(validateResetPasswordForm({ password: 'abcdefgh', passwordConfirmation: 'abcdefgi' }), {
    passwordConfirmation: 'Passwords do not match.',
  });
  assert.deepEqual(validateResetPasswordForm({ password: 'abcdefgh', passwordConfirmation: 'abcdefgh' }), {});
  assert.equal(validateResetPasswordField('password', { password: '', passwordConfirmation: '' }), 'Password is required.');
  assert.equal(validateRequired('', 'Widget'), 'Widget is required.');
  assert.equal(validateEmail('bad'), 'Enter a valid email address.');
  assert.equal(validateName(''), 'Full name is required.');
  assert.equal(validatePassword('abcdefgh'), '');
  assert.equal(validatePasswordConfirmation('abcdefgh', 'abcdefgh'), '');
});

test('profile, collaboration request, and message validators enforce backend limits', () => {
  assert.deepEqual(validateProfileForm(), { name: 'Full name is required.' });
  assert.deepEqual(validateProfileForm({ name: '   ' }), { name: 'Full name is required.' });
  assert.deepEqual(validateProfileForm({ name: 'a'.repeat(256) }), {
    name: 'Full name must not exceed 255 characters.',
  });
  assert.deepEqual(validateProfileForm({ name: 'Ada', bio: 'a'.repeat(2001), location: 'a'.repeat(256) }), {
    bio: 'Bio must not exceed 2000 characters.',
    location: 'Location must not exceed 255 characters.',
  });
  assert.deepEqual(
    validateProfileForm({ name: 'Ada', bio: 'a'.repeat(2000), location: 'a'.repeat(255) }),
    {},
  );

  assert.deepEqual(validateCollaborationRequestForm({ message: '' }), {});
  assert.deepEqual(validateCollaborationRequestForm({ message: 'a'.repeat(2000) }), {});
  assert.deepEqual(validateCollaborationRequestForm({ message: 'a'.repeat(2001) }), {
    message: 'The message must not exceed 2000 characters.',
  });

  assert.deepEqual(validateMessageForm({ body: '' }), { body: 'Enter a message.' });
  assert.deepEqual(validateMessageForm({ body: '   ' }), { body: 'Enter a message.' });
  assert.deepEqual(validateMessageForm({ body: 'a'.repeat(5000) }), {});
  assert.deepEqual(validateMessageForm({ body: 'a'.repeat(5001) }), {
    body: 'Messages must not exceed 5000 characters.',
  });
});

test('deal validation and error mapping mirror the backend deal rules', () => {
  assert.deepEqual(validateDealForm(), {
    title: 'A deal title is required.',
    proposedAmount: 'Enter an amount greater than 0 with up to 2 decimal places.',
    currency: 'Select USD, EUR or GBP.',
  });
  assert.deepEqual(validateDealForm({}, { requireCounterpart: true }).counterpartId, 'Select a participant.');

  const valid = {
    counterpartId: 'user-1',
    title: 'Series A',
    proposedAmount: '1500000.00',
    currency: 'USD',
    description: 'Growth round',
    expectedCloseDate: '2999-01-01',
  };
  assert.deepEqual(validateDealForm(valid, { requireCounterpart: true }), {});

  assert.equal(validateDealForm({ ...valid, title: 'a'.repeat(151) }).title, 'The deal title must not exceed 150 characters.');
  assert.equal(validateDealForm({ ...valid, proposedAmount: '0' }).proposedAmount, 'Enter an amount greater than 0 with up to 2 decimal places.');
  assert.equal(validateDealForm({ ...valid, proposedAmount: '12.345' }).proposedAmount, 'Enter an amount greater than 0 with up to 2 decimal places.');
  assert.equal(validateDealForm({ ...valid, currency: 'JPY' }).currency, 'Select USD, EUR or GBP.');
  assert.equal(validateDealForm({ ...valid, description: 'a'.repeat(5001) }).description, 'The description must not exceed 5000 characters.');
  assert.equal(validateDealForm({ ...valid, expectedCloseDate: 'not-a-date' }).expectedCloseDate, 'Enter a valid expected close date.');
  assert.equal(validateDealForm({ ...valid, expectedCloseDate: '2000-01-01' }).expectedCloseDate, 'The expected close date cannot be in the past.');
  assert.deepEqual(
    validateDealForm(
      { ...valid, expectedCloseDate: '2000-01-01' },
      { requireCounterpart: true, requireFutureCloseDate: false },
    ),
    {},
  );

  assert.equal(dealErrorMessage({ status: 0 }), NETWORK_MESSAGE);
  assert.match(dealErrorMessage({ status: 401 }), /session has expired/i);
  assert.match(dealErrorMessage({ status: 403 }), /not authorized/i);
  assert.equal(dealErrorMessage({ status: 422, message: 'Deal update failed.' }), 'Deal update failed.');
  assert.equal(dealErrorMessage(null), 'Something went wrong. Please try again.');
  assert.deepEqual(
    dealFieldErrors({ errors: { proposedAmount: ['The proposed amount must be a valid amount.'] } }),
    { proposedAmount: 'The proposed amount must be a valid amount.' },
  );
});

test('wallet and escrow validation and error mapping match backend rules', () => {
  assert.deepEqual(validateWalletEntryForm(), {
    amount: 'Enter an amount.',
    currency: 'Select USD, EUR or GBP.',
  });
  assert.deepEqual(validateWalletEntryForm({ amount: '0', currency: 'USD' }), {
    amount: 'Enter an amount greater than 0 with up to 2 decimal places.',
  });
  assert.deepEqual(validateWalletEntryForm({ amount: '10.123', currency: 'USD' }), {
    amount: 'Enter an amount greater than 0 with up to 2 decimal places.',
  });
  assert.deepEqual(validateWalletEntryForm({ amount: '10.50', currency: 'JPY' }), {
    currency: 'Select USD, EUR or GBP.',
  });
  assert.deepEqual(validateWalletEntryForm({ amount: '10.50', currency: 'EUR', note: 'a'.repeat(256) }), {
    note: 'The note must not exceed 255 characters.',
  });
  assert.deepEqual(validateWalletEntryForm({ amount: '10.50', currency: 'EUR', note: 'Top up' }), {});

  assert.deepEqual(validateEscrowForm(), {
    deal: 'Select an accepted deal to create an escrow.',
    currency: 'Select USD, EUR or GBP.',
  });
  assert.deepEqual(validateEscrowForm({ dealId: 'deal-1', amount: '', currency: 'USD' }), {});
  assert.deepEqual(validateEscrowForm({ dealId: 'deal-1', amount: '0', currency: 'USD' }), {
    amount: 'Enter an amount greater than 0 with up to 2 decimal places.',
  });
  assert.deepEqual(validateEscrowForm({ dealId: 'deal-1', amount: '12.345', currency: 'USD' }), {
    amount: 'Enter an amount greater than 0 with up to 2 decimal places.',
  });
  assert.deepEqual(validateEscrowForm({ dealId: 'deal-1', amount: '100.00', currency: 'GBP' }), {});

  assert.equal(paymentErrorMessage({ status: 0 }), NETWORK_MESSAGE);
  assert.match(paymentErrorMessage({ status: 401 }), /session has expired/i);
  assert.match(paymentErrorMessage({ status: 403 }), /not authorized/i);
  assert.match(paymentErrorMessage({ status: 409 }), /already processed/i);
  assert.equal(paymentErrorMessage({ status: 422, message: 'Insufficient simulated balance.' }), 'Insufficient simulated balance.');
  assert.equal(paymentErrorMessage(null), 'Something went wrong. Please try again.');
  assert.deepEqual(
    paymentFieldErrors({ errors: { idempotencyKey: ['The idempotency key has already been used.'] } }),
    { idempotencyKey: 'The idempotency key has already been used.' },
  );
});

test('meeting validation and error mapping mirror the backend meeting rules', () => {
  assert.deepEqual(validateMeetingForm(), {
    title: 'A meeting title is required.',
    startsAt: 'Start time is required.',
    endsAt: 'End time is required.',
    timezone: 'Select a timezone.',
    meetingType: 'Select a meeting type.',
    participantIds: 'Select at least one participant.',
  });

  const valid = {
    title: 'Intro call',
    description: 'Context',
    agenda: 'Next steps',
    startsAt: '2027-01-01T10:00',
    endsAt: '2027-01-01T11:00',
    timezone: 'UTC',
    meetingType: 'virtual',
    location: '',
    participantIds: ['user-1'],
  };
  assert.deepEqual(validateMeetingForm(valid), {});

  assert.equal(validateMeetingForm({ ...valid, title: 'a'.repeat(151) }).title, 'The meeting title must not exceed 150 characters.');
  assert.equal(validateMeetingForm({ ...valid, endsAt: '2027-01-01T10:00' }).endsAt, 'The end time must be after the start time.');
  assert.equal(validateMeetingForm({ ...valid, endsAt: '2027-01-01T09:00' }).endsAt, 'The end time must be after the start time.');
  assert.equal(validateMeetingForm({ ...valid, startsAt: 'bad-date' }).endsAt, 'Enter valid start and end times.');
  assert.equal(validateMeetingForm({ ...valid, timezone: '' }).timezone, 'Select a timezone.');
  assert.equal(validateMeetingForm({ ...valid, meetingType: 'telepathy' }).meetingType, 'Select a meeting type.');
  assert.equal(
    validateMeetingForm({ ...valid, meetingType: 'in_person', location: '' }).location,
    'A location is required for in-person meetings.',
  );
  assert.deepEqual(validateMeetingForm({ ...valid, meetingType: 'in_person', location: '123 Main St' }), {});
  assert.equal(validateMeetingForm({ ...valid, location: 'a'.repeat(256) }).location, 'The location must not exceed 255 characters.');
  assert.equal(validateMeetingForm({ ...valid, description: 'a'.repeat(5001) }).description, 'The description must not exceed 5000 characters.');
  assert.equal(validateMeetingForm({ ...valid, agenda: 'a'.repeat(5001) }).agenda, 'The agenda must not exceed 5000 characters.');
  assert.equal(validateMeetingForm({ ...valid, participantIds: [] }).participantIds, 'Select at least one participant.');
  assert.deepEqual(
    validateMeetingForm({ ...valid, participantIds: [] }, { isEditing: true }),
    {},
  );

  assert.equal(meetingErrorMessage({ status: 0 }), NETWORK_MESSAGE);
  assert.match(meetingErrorMessage({ status: 401 }), /session has expired/i);
  assert.match(meetingErrorMessage({ status: 403 }), /not authorized/i);
  assert.match(meetingErrorMessage({ status: 404 }), /no longer available/i);
  assert.equal(meetingErrorMessage({ status: 422, message: 'Meeting update failed.' }), 'Meeting update failed.');
  assert.equal(meetingErrorMessage(null), 'Something went wrong. Please try again.');
  assert.deepEqual(
    meetingFieldErrors({ errors: { 'participantIds.0': ['The selected participant is invalid.'] } }),
    { participantIds: 'The selected participant is invalid.' },
  );
});

test('document validation and error mapping mirror backend file and share rules', () => {
  assert.equal(validateDocumentFile(null), 'Select a file to upload.');
  assert.match(validateDocumentFile({ name: 'payload.exe', size: 10 }), /Choose a PDF/);
  assert.match(
    validateDocumentFile({ name: 'report.pdf', size: MAX_DOCUMENT_SIZE_BYTES + 1 }),
    /10 MB/,
  );
  assert.equal(validateDocumentFile({ name: 'report.PDF', size: 1000 }), '');
  assert.equal(validateDocumentFile({ name: 'notes.txt', size: MAX_DOCUMENT_SIZE_BYTES }), '');

  assert.deepEqual(validateDocumentUploadForm(), {
    file: 'Select a file to upload.',
    category: 'Select a document category.',
  });
  assert.deepEqual(
    validateDocumentUploadForm({
      file: { name: 'deck.pdf', size: 1000 },
      category: 'pitch_deck',
      description: 'Investor deck',
    }),
    {},
  );
  assert.deepEqual(
    validateDocumentUploadForm({
      file: { name: 'deck.pdf', size: 1000 },
      category: 'not-a-category',
      description: 'a'.repeat(1001),
    }),
    {
      category: 'Select a document category.',
      description: 'The description must not exceed 1000 characters.',
    },
  );

  assert.deepEqual(validateShareForm(), {
    recipientId: 'Select a recipient to share this document with.',
    permission: 'Select a sharing permission.',
  });
  assert.deepEqual(validateShareForm({ recipientId: 'user-1', permission: 'view' }), {});
  assert.deepEqual(validateShareForm({ recipientId: 'user-1', permission: 'download' }), {});
  assert.deepEqual(validateShareForm({ recipientId: 'user-1', permission: 'owner' }), {
    permission: 'Select a sharing permission.',
  });
  assert.deepEqual(validateShareForm({ recipientId: 'user-1', permission: 'view', expiresAt: 'not-a-date' }), {
    expiresAt: 'Enter a valid expiration date.',
  });
  assert.deepEqual(
    validateShareForm({ recipientId: 'user-1', permission: 'view', expiresAt: '2000-01-01T00:00:00Z' }),
    { expiresAt: 'The expiration date must be in the future.' },
  );
  assert.deepEqual(
    validateShareForm({ recipientId: 'user-1', permission: 'view', expiresAt: '2999-01-01T00:00:00Z' }),
    {},
  );

  assert.equal(documentErrorMessage({ status: 0 }), NETWORK_MESSAGE);
  assert.match(documentErrorMessage({ status: 401 }), /session has expired/i);
  assert.match(documentErrorMessage({ status: 403 }), /permission/i);
  assert.match(documentErrorMessage({ status: 404 }), /could not be found/i);
  assert.equal(
    documentErrorMessage({ status: 422, errors: { file: ['The file must be a PDF.'] } }),
    'The file must be a PDF.',
  );
  assert.equal(documentErrorMessage(null), 'Something went wrong. Please try again.');
  assert.deepEqual(
    documentFieldErrors({ errors: { expiresAt: ['The expiration date must be after now.'] } }),
    { expiresAt: 'The expiration date must be after now.' },
  );
});

test('shared Input, Select, Textarea, Checkbox, FieldError, and FormAlert are accessible', () => {
  const input = read('components/ui/Input.jsx');
  const select = read('components/ui/Select.jsx');
  const textarea = read('components/ui/Textarea.jsx');
  const checkbox = read('components/ui/Checkbox.jsx');
  const fieldError = read('components/ui/FieldError.jsx');
  const formAlert = read('components/ui/FormAlert.jsx');
  const css = read('index.css');

  assert.match(input, /export const Input = forwardRef/);
  assert.match(input, /const generatedId = useId\(\)/);
  assert.match(input, /const inputId = id \|\| generatedId/);
  assert.match(input, /htmlFor=\{inputId\}/);
  assert.match(input, /aria-invalid=\{error \? 'true' : ariaInvalid\}/);
  assert.match(input, /aria-describedby=\{describedBy\}/);
  assert.match(input, /const errorId = `\$\{inputId\}-error`/);
  assert.match(input, /const helperId = `\$\{inputId\}-helper`/);
  assert.match(input, /form-control \$\{error \? 'form-control-error' : ''\}/);
  assert.match(input, /aria-label=\{showPassword \? 'Hide password' : 'Show password'\}/);
  assert.match(input, /aria-pressed=\{showPassword\}/);
  assert.match(input, /type="button"/);
  assert.match(input, /required &&/);
  assert.match(input, /\{helperText && !error && \(/);
  assert.match(input, /\{error && \(/);
  assert.match(input, /<p id=\{errorId\} className="form-error">/);
  assert.match(input, /<p id=\{helperId\} className="form-helper">/);
  assert.match(input, /disabled=\{disabled\}/);

  for (const [name, source] of [
    ['Select', select],
    ['Textarea', textarea],
  ]) {
    assert.match(source, new RegExp(`export const ${name} = forwardRef`));
    assert.match(source, /const generatedId = useId\(\)/);
    assert.match(source, /htmlFor=\{/);
    assert.match(source, /aria-invalid=\{error \? 'true' : ariaInvalid\}/);
    assert.match(source, /aria-describedby=\{describedBy\}/);
    assert.match(source, /form-control-error/);
    assert.match(source, /\{helperText && !error && \(/);
    assert.match(source, /\{error && \(/);
  }
  assert.match(select, /form-select/);
  assert.match(textarea, /min-h-\[96px\]/);

  assert.match(checkbox, /export const Checkbox = forwardRef/);
  assert.match(checkbox, /htmlFor=\{checkboxId\}/);
  assert.match(checkbox, /type="checkbox"/);
  assert.match(checkbox, /form-checkbox/);
  assert.match(checkbox, /aria-invalid=\{error \? 'true' : ariaInvalid\}/);
  assert.match(checkbox, /aria-describedby=\{describedBy\}/);

  assert.match(fieldError, /if \(!children\) return null/);
  assert.match(fieldError, /<p id=\{id\}/);
  assert.match(fieldError, /form-error/);
  assert.match(fieldError, /aria-hidden="true"/);

  assert.match(formAlert, /const defaultRole = variant === 'error' \? 'alert' : 'status'/);
  assert.match(formAlert, /role=\{role \|\| defaultRole\}/);
  assert.match(formAlert, /'status'/);
  assert.match(formAlert, /variant = 'error'/);
  assert.match(formAlert, /error:/);
  assert.match(formAlert, /success:/);
  assert.match(formAlert, /warning:/);
  assert.match(formAlert, /info:/);
  assert.match(formAlert, /aria-hidden="true"/);

  for (const className of [
    '.form-label',
    '.form-control',
    '.form-control-error',
    '.form-select',
    '.form-checkbox',
    '.form-helper',
    '.form-error',
  ]) {
    assert.ok(css.includes(className), `index.css must define ${className}`);
  }
  assert.match(css, /focus:border-primary-500/);
  assert.match(css, /disabled:/);
});

test('auth pages wire shared validation, blur handling, and backend field errors', () => {
  const login = read('pages/auth/LoginPage.jsx');
  const register = read('pages/auth/RegisterPage.jsx');
  const forgot = read('pages/auth/ForgotPasswordPage.jsx');
  const reset = read('pages/auth/ResetPasswordPage.jsx');
  const authContext = read('context/AuthContext.jsx');

  assert.match(login, /validateLoginForm/);
  assert.match(login, /validateLoginField/);
  assert.match(login, /onBlur=\{handleBlur\('email'\)\}/);
  assert.match(login, /onBlur=\{handleBlur\('password'\)\}/);
  assert.match(login, /noValidate/);
  assert.match(login, /authErrorMessage/);
  assert.match(login, /normalizeFieldErrors/);
  assert.match(login, /error=\{fieldErrors\.email\}/);
  assert.match(login, /error=\{fieldErrors\.password\}/);
  assert.match(login, /<FormAlert/);

  assert.match(register, /validateRegistrationForm/);
  assert.match(register, /PasswordRequirements/);
  assert.match(register, /id="register-password-requirements"/);
  assert.match(register, /aria-describedby="register-password-requirements"/);
  assert.match(register, /passwordConfirmation/);
  assert.match(register, /password_confirmation/);
  assert.match(register, /normalizeFieldErrors/);
  assert.match(register, /<Checkbox/);
  assert.match(register, /termsAccepted/);
  assert.match(register, /noValidate/);
  assert.match(register, /<FormAlert/);
  assert.match(register, /validateOne\('terms'\)/);

  assert.match(forgot, /validateForgotPasswordForm/);
  assert.match(forgot, /onBlur=/);
  assert.match(forgot, /authErrorMessage/);
  assert.match(forgot, /normalizeFieldErrors/);
  assert.match(forgot, /noValidate/);

  assert.match(reset, /validateResetPasswordForm/);
  assert.match(reset, /PasswordRequirements/);
  assert.match(reset, /id="reset-password-requirements"/);
  assert.match(reset, /aria-describedby="reset-password-requirements"/);
  assert.match(reset, /authErrorMessage/);
  assert.match(reset, /normalizeFieldErrors/);
  assert.match(reset, /password_confirmation/);
  assert.match(reset, /noValidate/);

  assert.match(
    authContext,
    /register = useCallback\(async \(name, email, password, role, passwordConfirmation\)/,
  );
  assert.match(
    authContext,
    /resetPassword = useCallback\(async \(token, newPassword, email, passwordConfirmation\)/,
  );
  assert.equal(
    (authContext.match(/password_confirmation: passwordConfirmation \?\? ''/g) || []).length,
    2,
    'both register and reset password requests must send the confirmation field',
  );
});

test('profile and collaboration forms use shared controls with blur and backend errors', () => {
  const settings = read('pages/settings/SettingsPage.jsx');
  const profile = read('pages/profile/EntrepreneurProfile.jsx');
  const collaborationCard = read('components/collaboration/CollaborationRequestCard.jsx');

  assert.match(settings, /validateProfileForm/);
  assert.match(settings, /normalizeFieldErrors/);
  assert.match(settings, /apiErrorMessage/);
  assert.match(settings, /onBlur=\{handleBlur\('name'\)\}/);
  assert.match(settings, /onBlur=\{handleBlur\('bio'\)\}/);
  assert.match(settings, /onBlur=\{handleBlur\('location'\)\}/);
  assert.match(settings, /noValidate/);
  assert.match(settings, /error=\{fieldErrors\.name\}/);
  assert.match(settings, /error=\{fieldErrors\.bio\}/);
  assert.match(settings, /error=\{fieldErrors\.location\}/);
  assert.match(settings, /<FormAlert variant="success" title="Saved">/);
  assert.match(settings, /Profile updated successfully\./);
  assert.match(settings, /DemoNotice/);

  assert.match(profile, /validateCollaborationRequestForm/);
  assert.match(profile, /normalizeFieldErrors/);
  assert.match(profile, /apiErrorMessage/);
  assert.match(profile, /requestFieldErrors/);
  assert.match(profile, /<Textarea/);
  assert.match(profile, /maxLength=\{2000\}/);
  assert.match(profile, /onBlur=\{handleRequestMessageBlur\}/);
  assert.match(profile, /error=\{requestFieldErrors\.message\}/);
  assert.match(profile, /noValidate/);
  assert.match(profile, /requestMessageRef\.current\?\.focus\(\)/);
  assert.ok(
    profile.indexOf('await collaborationApi.create') < profile.indexOf('setRequested(true)'),
    'a request only becomes pending after the API call succeeds',
  );
  const catchBlock = profile.slice(profile.indexOf('} catch (requestError) {'));
  assert.doesNotMatch(
    catchBlock.slice(0, 900),
    /setRequested\(true\)/,
    'failed requests must not mark collaboration as requested',
  );

  assert.match(collaborationCard, /FormAlert/);
  assert.match(collaborationCard, /normalizeFieldErrors/);
  assert.match(collaborationCard, /apiErrorMessage/);
  assert.doesNotMatch(collaborationCard, /toast/);
});

test('deal, meeting, document, payment, and message forms wire field-level feedback', () => {
  const createDeal = read('components/deals/CreateDealModal.jsx');
  const dealDetails = read('components/deals/DealDetailsModal.jsx');
  const meetingForm = read('components/meetings/MeetingFormModal.jsx');
  const meetingDetails = read('components/meetings/MeetingDetailsModal.jsx');
  const documentUpload = read('components/documents/DocumentUploadModal.jsx');
  const shareDocument = read('components/documents/ShareDocumentModal.jsx');
  const createEscrow = read('components/payments/CreateEscrowModal.jsx');
  const depositWithdraw = read('components/payments/DepositWithdrawModal.jsx');
  const escrowDetails = read('components/payments/EscrowDetailsModal.jsx');
  const chat = read('pages/chat/ChatPage.jsx');
  const help = read('pages/help/HelpPage.jsx');

  assert.match(createDeal, /validateDealForm/);
  assert.match(createDeal, /dealFieldErrors/);
  assert.match(createDeal, /noValidate/);
  assert.match(createDeal, /onBlur=\{handleBlur\('title'\)\}/);
  assert.match(createDeal, /error=\{fieldErrors\.title\}/);
  assert.match(createDeal, /<Select/);
  assert.match(createDeal, /<Textarea/);
  const createDealCatch = createDeal.slice(createDeal.indexOf('} catch (error) {'));
  assert.match(createDealCatch, /setFieldErrors\(nextFieldErrors\)/);
  assert.doesNotMatch(createDealCatch.slice(0, 400), /setForm\(emptyForm\)/);

  assert.match(dealDetails, /validateDealForm/);
  assert.match(dealDetails, /requireFutureCloseDate: false/);
  assert.match(dealDetails, /dealFieldErrors/);
  assert.match(dealDetails, /setLinkError/);
  assert.match(dealDetails, /linkFieldErrors\.documentId/);
  assert.match(dealDetails, /noValidate/);
  assert.match(dealDetails, /onBlur=\{validateEditField\('title'\)\}/);
  assert.match(dealDetails, /error=\{fieldErrors\.proposedAmount\}/);
  assert.ok(
    (dealDetails.match(/disabled=\{financialTermsLocked \|\| isSaving\}/g) || []).length >= 2,
    'locked financial fields must remain disabled while saving',
  );

  assert.match(meetingForm, /validateMeetingForm/);
  assert.match(meetingForm, /meetingFieldErrors/);
  assert.match(meetingForm, /noValidate/);
  assert.match(meetingForm, /onBlur=\{validateField\('title'\)\}/);
  assert.match(meetingForm, /error=\{fieldErrors\.title\}/);
  assert.match(meetingForm, /FieldError id="meeting-participants-error"/);
  assert.match(meetingForm, /role="group"/);
  assert.match(meetingForm, /participantsRef/);

  assert.match(meetingDetails, /meetingFieldErrors/);
  assert.match(meetingDetails, /<Textarea/);
  assert.match(meetingDetails, /maxLength=\{1000\}/);
  assert.match(meetingDetails, /error=\{fieldErrors\.reason\}/);
  assert.match(meetingDetails, /nextFieldErrors\.reason/);

  assert.match(documentUpload, /validateDocumentFile/);
  assert.match(documentUpload, /validateDocumentUploadForm/);
  assert.match(documentUpload, /documentFieldErrors/);
  assert.match(documentUpload, /noValidate/);
  assert.match(documentUpload, /role="button"/);
  assert.match(documentUpload, /tabIndex=\{0\}/);
  assert.match(documentUpload, /onKeyDown=/);
  assert.match(documentUpload, /onDrop=\{handleDrop\}/);
  assert.match(documentUpload, /aria-invalid=\{fileError \? 'true' : undefined\}/);
  assert.match(documentUpload, /FieldError id="document-file-error"/);

  assert.match(shareDocument, /validateShareForm/);
  assert.match(shareDocument, /documentFieldErrors/);
  assert.match(shareDocument, /noValidate/);
  assert.match(shareDocument, /onBlur=\{validateField\('recipientId'\)\}/);
  assert.match(shareDocument, /error=\{fieldErrors\.expiresAt\}/);
  assert.match(shareDocument, /Document shared successfully\./);
  assert.match(shareDocument, /<FormAlert variant="success">/);

  assert.match(createEscrow, /validateEscrowForm/);
  assert.match(createEscrow, /paymentFieldErrors/);
  assert.match(createEscrow, /noValidate/);
  assert.match(createEscrow, /fieldErrors\.deal \|\| fieldErrors\.dealId/);
  assert.match(createEscrow, /FieldError id="escrow-currency-error"/);
  assert.match(createEscrow, /isPartialEscrowAmount/);
  assert.match(createEscrow, /Partial escrows are allowed/);
  assert.match(createEscrow, /This creates a partial escrow/);
  assert.match(createEscrow, /accepted deal\s+amount remains/);

  assert.match(depositWithdraw, /validateWalletEntryForm/);
  assert.match(depositWithdraw, /paymentFieldErrors/);
  assert.match(depositWithdraw, /noValidate/);
  assert.match(depositWithdraw, /onBlur=\{handleBlur\('amount'\)\}/);
  assert.match(depositWithdraw, /error=\{fieldErrors\.amount\}/);
  assert.match(depositWithdraw, /fieldErrors\.idempotencyKey/);
  assert.match(depositWithdraw, /Simulated deposit recorded/);
  assert.match(depositWithdraw, /<FormAlert variant="success">/);

  assert.match(escrowDetails, /paymentFieldErrors/);
  assert.match(escrowDetails, /<Textarea/);
  assert.match(escrowDetails, /maxLength=\{500\}/);
  assert.match(escrowDetails, /error=\{fieldErrors\.reason \|\| fieldErrors\.cancellationReason\}/);

  assert.match(chat, /validateMessageForm/);
  assert.match(chat, /normalizeFieldErrors/);
  assert.match(chat, /apiErrorMessage/);
  assert.match(chat, /sendFieldError/);
  assert.match(chat, /maxLength=\{5000\}/);
  assert.match(chat, /noValidate/);
  assert.match(chat, /error=\{sendFieldError\}/);

  assert.match(help, /DemoNotice/);
  assert.match(help, /does not send messages/);
  assert.match(help, /<Textarea/);
  assert.doesNotMatch(help, /<textarea/);
});

test('submit and filter forms use shared controls instead of raw selects and textareas', () => {
  const formFiles = [
    'pages/auth/LoginPage.jsx',
    'pages/auth/RegisterPage.jsx',
    'pages/auth/ForgotPasswordPage.jsx',
    'pages/auth/ResetPasswordPage.jsx',
    'pages/settings/SettingsPage.jsx',
    'pages/profile/EntrepreneurProfile.jsx',
    'pages/chat/ChatPage.jsx',
    'pages/help/HelpPage.jsx',
    'components/deals/CreateDealModal.jsx',
    'components/deals/DealDetailsModal.jsx',
    'components/meetings/MeetingFormModal.jsx',
    'components/meetings/MeetingDetailsModal.jsx',
    'components/documents/DocumentUploadModal.jsx',
    'components/documents/ShareDocumentModal.jsx',
    'components/payments/CreateEscrowModal.jsx',
    'components/payments/DepositWithdrawModal.jsx',
    'components/payments/EscrowDetailsModal.jsx',
  ];

  for (const file of formFiles) {
    const source = read(file);
    assert.doesNotMatch(source, /<select\b/, `${file} must use the shared Select component`);
    assert.doesNotMatch(source, /<textarea\b/, `${file} must use the shared Textarea component`);
    assert.match(
      source,
      /<(Input|Select|Textarea)\b/,
      `${file} must use a shared form control`,
    );
  }

  for (const file of [
    'pages/calendar/CalendarPage.jsx',
    'pages/deals/DealsPage.jsx',
    'pages/documents/DocumentsPage.jsx',
    'pages/payments/PaymentsPage.jsx',
    'components/payments/TransactionTable.jsx',
  ]) {
    const source = read(file);
    assert.match(source, /import \{ Select \} from /, `${file} must use shared Select for filters`);
    assert.doesNotMatch(source, /<select\b/, `${file} must not render a raw select`);
  }

  const walletCard = read('components/payments/WalletCard.jsx');
  assert.match(walletCard, /<select[\s\S]*?aria-label="Wallet currency"/);
});
