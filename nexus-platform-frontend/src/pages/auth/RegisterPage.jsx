import React, { useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { User, Mail, Lock, CircleDollarSign, Building2 } from 'lucide-react';
import { useAuth } from '../../context/AuthContext';
import { dashboardPathForRole } from '../../utils/roles';
import {
  validateRegistrationForm,
} from '../../utils/authValidation';
import {
  authErrorMessage,
  normalizeFieldErrors,
} from '../../utils/validation';
import { Button } from '../../components/ui/Button';
import { Input } from '../../components/ui/Input';
import { Checkbox } from '../../components/ui/Checkbox';
import { FieldError } from '../../components/ui/FieldError';
import { FormAlert } from '../../components/ui/FormAlert';
import { PasswordRequirements } from '../../components/auth/PasswordRequirements';

export const RegisterPage = () => {
  const [name, setName] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [role, setRole] = useState('entrepreneur');
  const [termsAccepted, setTermsAccepted] = useState(false);
  const [touched, setTouched] = useState({});
  const [fieldErrors, setFieldErrors] = useState({});
  const [formError, setFormError] = useState('');
  const [isLoading, setIsLoading] = useState(false);

  const nameRef = useRef(null);
  const emailRef = useRef(null);
  const passwordRef = useRef(null);
  const confirmPasswordRef = useRef(null);
  const termsRef = useRef(null);

  const { register } = useAuth();
  const navigate = useNavigate();

  const values = {
    name,
    email,
    password,
    passwordConfirmation: confirmPassword,
    role,
    termsAccepted,
  };

  const validateOne = (field, currentValues = values) =>
    validateRegistrationForm(currentValues)[field] || '';

  const markTouched = (field) => {
    setTouched((previous) => ({ ...previous, [field]: true }));
  };

  const setFieldError = (field, message) => {
    setFieldErrors((previous) => ({ ...previous, [field]: message || undefined }));
  };

  const updateTextField = (field, setter) => (event) => {
    const value = event.target.value;
    setter(value);
    setFormError('');
    setFieldError(field, '');

    if (field === 'password' && touched.passwordConfirmation) {
      const nextValues = { ...values, password: value };
      setFieldError('passwordConfirmation', validateOne('passwordConfirmation', nextValues));
    }

    if (field === 'passwordConfirmation' && touched.passwordConfirmation) {
      setFieldError(
        'passwordConfirmation',
        validateOne('passwordConfirmation', { ...values, passwordConfirmation: value }),
      );
    }
  };

  const handleBlur = (field) => () => {
    markTouched(field);
    setFieldError(field, validateOne(field));
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setFormError('');

    const validationErrors = validateRegistrationForm(values);
    setFieldErrors(validationErrors);
    setTouched({
      name: true,
      email: true,
      password: true,
      passwordConfirmation: true,
      role: true,
      terms: true,
    });

    if (Object.keys(validationErrors).length > 0) {
      const focusOrder = [
        ['name', nameRef],
        ['email', emailRef],
        ['password', passwordRef],
        ['passwordConfirmation', confirmPasswordRef],
        ['terms', termsRef],
      ];
      const firstInvalid = focusOrder.find(([field]) => validationErrors[field]);
      firstInvalid?.[1].current?.focus();
      return;
    }

    setIsLoading(true);
    try {
      const registeredUser = await register(
        name.trim(),
        email.trim(),
        password,
        role,
        confirmPassword,
      );
      navigate(dashboardPathForRole(registeredUser.role));
    } catch (err) {
      const serverErrors = normalizeFieldErrors(err);
      const nextFieldErrors = {};
      let otherError = '';

      Object.entries(serverErrors).forEach(([field, message]) => {
        if (
          field === 'password_confirmation' ||
          field === 'passwordConfirmation' ||
          (field === 'password' && /confirmation|match/i.test(message))
        ) {
          nextFieldErrors.passwordConfirmation = message;
        } else if (['name', 'email', 'password', 'role'].includes(field)) {
          nextFieldErrors[field] = message;
        } else if (!otherError) {
          otherError = message;
        }
      });

      setFieldErrors(nextFieldErrors);
      if (Object.keys(nextFieldErrors).length === 0) {
        setFormError(authErrorMessage(err, 'Unable to create your account. Please try again.'));
      } else if (otherError) {
        setFormError(otherError);
      }
      setIsLoading(false);
    }
  };

  return (
    <div className="flex min-h-screen flex-col justify-center bg-gray-50 px-4 py-8 sm:px-6 sm:py-12 lg:px-8">
      <div className="sm:mx-auto sm:w-full sm:max-w-md">
        <div className="flex justify-center">
          <div className="flex h-12 w-12 items-center justify-center rounded-xl bg-primary-600 shadow-sm">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" className="text-white">
              <path d="M20 7H4C2.89543 7 2 7.89543 2 9V19C2 20.1046 2.89543 21 4 21H20C21.1046 21 22 20.1046 22 19V9C22 7.89543 21.1046 7 20 7Z" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
              <path d="M16 21V5C16 3.89543 15.1046 3 14 3H10C8.89543 3 8 3.89543 8 5V21" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
            </svg>
          </div>
        </div>
        <h2 className="mt-6 text-center text-2xl font-bold tracking-tight text-gray-900 sm:text-3xl">
          Create your account
        </h2>
        <p className="mt-2 text-center text-sm text-gray-600">
          Join Business Nexus to connect with partners
        </p>
        <p className="mt-1 text-center text-xs text-gray-500">
          We will email you a verification link. Sensitive actions are available after you verify.
        </p>
      </div>

      <div className="mt-8 sm:mx-auto sm:w-full sm:max-w-md">
        <div className="rounded-xl bg-white px-5 py-8 shadow-sm ring-1 ring-gray-200 sm:px-10">
          {formError && (
            <FormAlert className="mb-5">{formError}</FormAlert>
          )}

          <form className="space-y-5" onSubmit={handleSubmit} noValidate>
            <div>
              <label id="register-role-label" className="form-label">
                I am registering as a
              </label>
              <div
                role="group"
                aria-labelledby="register-role-label"
                aria-describedby={fieldErrors.role ? 'register-role-error' : undefined}
                className="grid grid-cols-2 gap-3"
              >
                <button
                  type="button"
                  aria-pressed={role === 'entrepreneur'}
                  disabled={isLoading}
                  className={`flex min-h-[48px] items-center justify-center rounded-lg border px-4 py-2.5 text-sm font-medium transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 ${
                    role === 'entrepreneur'
                      ? 'border-primary-500 bg-primary-50 text-primary-700'
                      : 'border-gray-300 text-gray-700 hover:bg-gray-50'
                  }`}
                  onClick={() => {
                    setRole('entrepreneur');
                    setFormError('');
                    setFieldError('role', '');
                  }}
                >
                  <Building2 size={18} className="mr-2" aria-hidden="true" />
                  Entrepreneur
                </button>
                <button
                  type="button"
                  aria-pressed={role === 'investor'}
                  disabled={isLoading}
                  className={`flex min-h-[48px] items-center justify-center rounded-lg border px-4 py-2.5 text-sm font-medium transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 ${
                    role === 'investor'
                      ? 'border-primary-500 bg-primary-50 text-primary-700'
                      : 'border-gray-300 text-gray-700 hover:bg-gray-50'
                  }`}
                  onClick={() => {
                    setRole('investor');
                    setFormError('');
                    setFieldError('role', '');
                  }}
                >
                  <CircleDollarSign size={18} className="mr-2" aria-hidden="true" />
                  Investor
                </button>
              </div>
              <FieldError id="register-role-error">{fieldErrors.role}</FieldError>
            </div>

            <Input
              ref={nameRef}
              label="Full name"
              type="text"
              value={name}
              onChange={updateTextField('name', setName)}
              onBlur={handleBlur('name')}
              error={fieldErrors.name}
              placeholder="Your full name"
              autoComplete="name"
              maxLength={255}
              required
              fullWidth
              disabled={isLoading}
              startAdornment={<User size={18} />}
            />

            <Input
              ref={emailRef}
              label="Email address"
              type="email"
              value={email}
              onChange={updateTextField('email', setEmail)}
              onBlur={handleBlur('email')}
              error={fieldErrors.email}
              placeholder="you@example.com"
              autoComplete="email"
              maxLength={255}
              required
              fullWidth
              disabled={isLoading}
              startAdornment={<Mail size={18} />}
            />

            <div>
              <Input
                ref={passwordRef}
                label="Password"
                type="password"
                value={password}
                onChange={updateTextField('password', setPassword)}
                onBlur={handleBlur('password')}
                error={fieldErrors.password}
                placeholder="Create a password"
                autoComplete="new-password"
                required
                fullWidth
                disabled={isLoading}
                startAdornment={<Lock size={18} />}
                aria-describedby="register-password-requirements"
              />
              <PasswordRequirements
                id="register-password-requirements"
                password={password}
                confirmation={confirmPassword}
              />
            </div>

            <Input
              ref={confirmPasswordRef}
              label="Confirm password"
              type="password"
              value={confirmPassword}
              onChange={updateTextField('passwordConfirmation', setConfirmPassword)}
              onBlur={handleBlur('passwordConfirmation')}
              error={fieldErrors.passwordConfirmation}
              placeholder="Re-enter your password"
              autoComplete="new-password"
              required
              fullWidth
              disabled={isLoading}
              startAdornment={<Lock size={18} />}
            />

            <Checkbox
              ref={termsRef}
              id="terms"
              name="terms"
              checked={termsAccepted}
              onChange={(event) => {
                setTermsAccepted(event.target.checked);
                markTouched('terms');
                setFieldError(
                  'terms',
                  event.target.checked
                    ? ''
                    : 'You must agree to the Terms of Service and Privacy Policy.',
                );
              }}
              onBlur={() => {
                markTouched('terms');
                setFieldError('terms', validateOne('terms'));
              }}
              disabled={isLoading}
              error={fieldErrors.terms}
              label={
                <>
                  I agree to the{' '}
                  <a href="#" className="font-medium text-primary-600 hover:text-primary-500">
                    Terms of Service
                  </a>{' '}
                  and{' '}
                  <a href="#" className="font-medium text-primary-600 hover:text-primary-500">
                    Privacy Policy
                  </a>
                </>
              }
            />

            <Button
              type="submit"
              fullWidth
              isLoading={isLoading}
              className="min-h-[46px]"
            >
              Create account
            </Button>
          </form>

          <div className="mt-6">
            <div className="relative">
              <div className="absolute inset-0 flex items-center">
                <div className="w-full border-t border-gray-300" />
              </div>
              <div className="relative flex justify-center text-sm">
                <span className="px-2 bg-white text-gray-500">Or</span>
              </div>
            </div>
            <div className="mt-2 text-center">
              <p className="text-sm text-gray-600">
                Already have an account?{' '}
                <Link to="/login" className="font-medium text-primary-600 hover:text-primary-500">
                  Sign in
                </Link>
              </p>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
};
