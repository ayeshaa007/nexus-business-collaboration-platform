import React, { useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { Mail, ArrowLeft, CheckCircle2 } from 'lucide-react';
import { useAuth } from '../../context/AuthContext';
import { validateForgotPasswordForm } from '../../utils/authValidation';
import { authErrorMessage, normalizeFieldErrors } from '../../utils/validation';
import { Button } from '../../components/ui/Button';
import { Input } from '../../components/ui/Input';
import { FormAlert } from '../../components/ui/FormAlert';

export const ForgotPasswordPage = () => {
  const [email, setEmail] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});
  const [formError, setFormError] = useState('');
  const [isLoading, setIsLoading] = useState(false);
  const [isSubmitted, setIsSubmitted] = useState(false);
  const emailRef = useRef(null);

  const { forgotPassword } = useAuth();

  const validateEmailField = () => validateForgotPasswordForm({ email }).email || '';

  const handleSubmit = async (e) => {
    e.preventDefault();
    setFormError('');

    const validationErrors = validateForgotPasswordForm({ email });
    setFieldErrors(validationErrors);

    if (validationErrors.email) {
      emailRef.current?.focus();
      return;
    }

    setIsLoading(true);
    try {
      await forgotPassword(email.trim());
      setIsSubmitted(true);
    } catch (err) {
      const serverErrors = normalizeFieldErrors(err);
      if (serverErrors.email) {
        setFieldErrors({ email: serverErrors.email });
      } else {
        setFieldErrors({});
        setFormError(
          authErrorMessage(err, 'Unable to send reset instructions. Please try again.'),
        );
      }
    } finally {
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
          Reset your password
        </h2>
        <p className="mt-2 text-center text-sm text-gray-600">
          Enter your email and we'll send you reset instructions
        </p>
      </div>

      <div className="mt-8 sm:mx-auto sm:w-full sm:max-w-md">
        <div className="rounded-xl bg-white px-5 py-8 shadow-sm ring-1 ring-gray-200 sm:px-10">
          {isSubmitted ? (
            <div className="text-center">
              <div className="mb-4 inline-flex h-16 w-16 items-center justify-center rounded-full bg-success-50">
                <CheckCircle2 size={28} className="text-success-600" aria-hidden="true" />
              </div>
              <h3 className="text-lg font-semibold text-gray-900">Check your email</h3>
              <p className="mt-2 text-sm text-gray-600">
                We've sent password reset instructions to <strong>{email.trim()}</strong>
              </p>
              <div className="mt-6">
                <Link to="/login">
                  <Button variant="outline" fullWidth leftIcon={<ArrowLeft size={18} />}>
                    Back to login
                  </Button>
                </Link>
              </div>
            </div>
          ) : (
            <>
              {formError && (
                <FormAlert className="mb-5">{formError}</FormAlert>
              )}

              <form className="space-y-5" onSubmit={handleSubmit} noValidate>
                <Input
                  ref={emailRef}
                  label="Email address"
                  type="email"
                  value={email}
                  onChange={(event) => {
                    setEmail(event.target.value);
                    setFieldErrors((previous) => ({ ...previous, email: undefined }));
                    setFormError('');
                  }}
                  onBlur={() => {
                    setFieldErrors((previous) => ({
                      ...previous,
                      email: validateEmailField() || undefined,
                    }));
                  }}
                  error={fieldErrors.email}
                  placeholder="you@example.com"
                  autoComplete="email"
                  fullWidth
                  required
                  disabled={isLoading}
                  startAdornment={<Mail size={18} />}
                />
                <Button
                  type="submit"
                  fullWidth
                  isLoading={isLoading}
                  className="min-h-[46px]"
                >
                  Send reset instructions
                </Button>
              </form>

              <div className="mt-4 text-center">
                <Link
                  to="/login"
                  className="inline-flex items-center text-sm font-medium text-primary-600 hover:text-primary-500"
                >
                  <ArrowLeft size={16} className="mr-1" aria-hidden="true" />
                  Back to login
                </Link>
              </div>
            </>
          )}
        </div>
      </div>
    </div>
  );
};
