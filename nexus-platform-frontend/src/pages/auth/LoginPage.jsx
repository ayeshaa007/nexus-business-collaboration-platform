import React, { useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { Mail, Lock, CircleDollarSign, Building2, LogIn } from 'lucide-react';
import { useAuth } from '../../context/AuthContext';
import { dashboardPathForRole } from '../../utils/roles';
import {
  validateLoginForm,
  validateLoginField,
} from '../../utils/authValidation';
import {
  authErrorMessage,
  normalizeFieldErrors,
} from '../../utils/validation';
import { Button } from '../../components/ui/Button';
import { Input } from '../../components/ui/Input';
import { Checkbox } from '../../components/ui/Checkbox';
import { FormAlert } from '../../components/ui/FormAlert';

export const LoginPage = () => {
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [role, setRole] = useState('entrepreneur');
  const [rememberMe, setRememberMe] = useState(false);
  const [fieldErrors, setFieldErrors] = useState({});
  const [formError, setFormError] = useState('');
  const [isLoading, setIsLoading] = useState(false);

  const emailRef = useRef(null);
  const passwordRef = useRef(null);

  const { login } = useAuth();
  const navigate = useNavigate();

  const values = { email, password };

  const updateField = (field) => (event) => {
    const nextValue = event.target.value;

    if (field === 'email') setEmail(nextValue);
    if (field === 'password') setPassword(nextValue);

    setFieldErrors((previous) => ({ ...previous, [field]: undefined }));
    setFormError('');
  };

  const handleBlur = (field) => () => {
    const message = validateLoginField(field, values);
    setFieldErrors((previous) => ({ ...previous, [field]: message || undefined }));
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setFormError('');

    const validationErrors = validateLoginForm(values);
    setFieldErrors(validationErrors);

    if (Object.keys(validationErrors).length > 0) {
      (validationErrors.email ? emailRef : passwordRef).current?.focus();
      return;
    }

    setIsLoading(true);
    try {
      const loggedInUser = await login(email.trim(), password, role);

      // If the user previously opened a verification link while signed out,
      // resume that link now that a session exists.
      let pendingVerificationUrl = null;
      try {
        pendingVerificationUrl = sessionStorage.getItem('nexus.pendingEmailVerificationUrl');
        if (pendingVerificationUrl) {
          sessionStorage.removeItem('nexus.pendingEmailVerificationUrl');
        }
      } catch {
        pendingVerificationUrl = null;
      }

      if (pendingVerificationUrl) {
        navigate(`/verify-email?url=${encodeURIComponent(pendingVerificationUrl)}`);
        return;
      }

      navigate(dashboardPathForRole(loggedInUser.role));
    } catch (err) {
      const serverErrors = normalizeFieldErrors(err);
      const nextFieldErrors = {};
      let otherError = '';

      Object.entries(serverErrors).forEach(([field, message]) => {
        if (field === 'email' || field === 'password') {
          nextFieldErrors[field] = message;
        } else if (!otherError) {
          otherError = message;
        }
      });

      setFieldErrors(nextFieldErrors);
      if (Object.keys(nextFieldErrors).length === 0) {
        setFormError(authErrorMessage(err, 'Unable to sign in. Please try again.'));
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
          Sign in to Business Nexus
        </h2>
        <p className="mt-2 text-center text-sm text-gray-600">
          Connect with investors and entrepreneurs
        </p>
      </div>

      <div className="mt-8 sm:mx-auto sm:w-full sm:max-w-md">
        <div className="rounded-xl bg-white px-5 py-8 shadow-sm ring-1 ring-gray-200 sm:px-10">
          {formError && (
            <FormAlert className="mb-5">{formError}</FormAlert>
          )}

          <form className="space-y-5" onSubmit={handleSubmit} noValidate>
            <div>
              <label id="login-role-label" className="form-label">
                I am a
              </label>
              <div
                role="group"
                aria-labelledby="login-role-label"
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
                  }}
                >
                  <CircleDollarSign size={18} className="mr-2" aria-hidden="true" />
                  Investor
                </button>
              </div>
            </div>

            <Input
              ref={emailRef}
              label="Email address"
              type="email"
              value={email}
              onChange={updateField('email')}
              onBlur={handleBlur('email')}
              error={fieldErrors.email}
              placeholder="you@example.com"
              autoComplete="email"
              fullWidth
              required
              disabled={isLoading}
              startAdornment={<Mail size={18} />}
            />

            <Input
              ref={passwordRef}
              label="Password"
              type="password"
              value={password}
              onChange={updateField('password')}
              onBlur={handleBlur('password')}
              error={fieldErrors.password}
              placeholder="Enter your password"
              autoComplete="current-password"
              fullWidth
              required
              disabled={isLoading}
              startAdornment={<Lock size={18} />}
            />

            <div className="flex flex-wrap items-center justify-between gap-3">
              <Checkbox
                id="remember-me"
                name="remember-me"
                label="Remember me"
                checked={rememberMe}
                onChange={(event) => setRememberMe(event.target.checked)}
                disabled={isLoading}
              />
              <div className="text-sm">
                <Link to="/forgot-password" className="font-medium text-primary-600 hover:text-primary-500">
                  Forgot your password?
                </Link>
              </div>
            </div>

            <Button
              type="submit"
              fullWidth
              isLoading={isLoading}
              leftIcon={<LogIn size={18} />}
              className="min-h-[46px]"
            >
              Sign in
            </Button>
          </form>

          {/*
            Demo account shortcuts are a local-development convenience only.
            Vite replaces import.meta.env.DEV with false in production builds,
            so this block (and its credentials) is removed from the bundle.
          */}
          {import.meta.env.DEV && (
            <div className="mt-6">
              <div className="relative">
                <div className="absolute inset-0 flex items-center">
                  <div className="w-full border-t border-gray-300" />
                </div>
                <div className="relative flex justify-center text-sm">
                  <span className="px-2 bg-white text-gray-500">Demo Accounts (development only)</span>
                </div>
              </div>

              <div className="mt-4 grid grid-cols-2 gap-3">
                <Button
                  variant="outline"
                  onClick={() => {
                    setEmail('sarah@techwave.io');
                    setPassword('password123');
                    setRole('entrepreneur');
                    setFieldErrors({});
                    setFormError('');
                  }}
                  leftIcon={<Building2 size={16} />}
                >
                  Entrepreneur Demo
                </Button>
                <Button
                  variant="outline"
                  onClick={() => {
                    setEmail('michael@vcinnovate.com');
                    setPassword('password123');
                    setRole('investor');
                    setFieldErrors({});
                    setFormError('');
                  }}
                  leftIcon={<CircleDollarSign size={16} />}
                >
                  Investor Demo
                </Button>
              </div>
            </div>
          )}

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
                Don't have an account?{' '}
                <Link to="/register" className="font-medium text-primary-600 hover:text-primary-500">
                  Sign up
                </Link>
              </p>
            </div>
          </div>
        </div>
      </div>
    </div>
  );
};
