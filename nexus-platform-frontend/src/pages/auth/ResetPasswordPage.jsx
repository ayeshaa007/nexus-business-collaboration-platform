import React, { useRef, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { Lock } from 'lucide-react';
import { useAuth } from '../../context/AuthContext';
import {
  validateResetPasswordForm,
} from '../../utils/authValidation';
import {
  authErrorMessage,
  normalizeFieldErrors,
} from '../../utils/validation';
import { Button } from '../../components/ui/Button';
import { Input } from '../../components/ui/Input';
import { FormAlert } from '../../components/ui/FormAlert';
import { PasswordRequirements } from '../../components/auth/PasswordRequirements';

export const ResetPasswordPage = () => {
  const [password, setPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});
  const [formError, setFormError] = useState('');
  const [isLoading, setIsLoading] = useState(false);

  const passwordRef = useRef(null);
  const confirmPasswordRef = useRef(null);

  const { resetPassword } = useAuth();
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const token = searchParams.get('token') || '';
  const email = searchParams.get('email') || '';

  const values = {
    password,
    passwordConfirmation: confirmPassword,
  };

  const validateField = (field, currentValues = values) =>
    validateResetPasswordForm(currentValues)[field] || '';

  const updateField = (field, setter) => (event) => {
    const value = event.target.value;
    setter(value);
    setFieldErrors((previous) => ({ ...previous, [field]: undefined }));
    setFormError('');

    if (field === 'password' && confirmPassword) {
      setFieldErrors((previous) => ({
        ...previous,
        passwordConfirmation:
          validateField('passwordConfirmation', {
            ...values,
            password: value,
          }) || undefined,
      }));
    }
  };

  const handleBlur = (field) => () => {
    setFieldErrors((previous) => ({
      ...previous,
      [field]: validateField(field) || undefined,
    }));
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setFormError('');

    const validationErrors = validateResetPasswordForm(values);
    setFieldErrors(validationErrors);

    if (Object.keys(validationErrors).length > 0) {
      (validationErrors.password ? passwordRef : confirmPasswordRef).current?.focus();
      return;
    }

    setIsLoading(true);
    try {
      await resetPassword(token, password, email, confirmPassword);
      navigate('/login');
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
        } else if (field === 'password') {
          nextFieldErrors.password = message;
        } else if (!otherError) {
          otherError = message;
        }
      });

      setFieldErrors(nextFieldErrors);
      if (otherError) {
        setFormError(otherError);
      } else if (Object.keys(nextFieldErrors).length === 0) {
        setFormError(
          authErrorMessage(err, 'Unable to reset your password. Please try again.'),
        );
      }
    } finally {
      setIsLoading(false);
    }
  };

  return (
    <div className="min-h-screen bg-gray-50 flex flex-col justify-center py-12 sm:px-6 lg:px-8">
      <div className="sm:mx-auto sm:w-full sm:max-w-md">
        <div className="flex justify-center">
          <div className="w-12 h-12 bg-primary-600 rounded-md flex items-center justify-center">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg" className="text-white">
              <path d="M20 7H4C2.89543 7 2 7.89543 2 9V19C2 20.1046 2.89543 21 4 21H20C21.1046 21 22 20.1046 22 19V9C22 7.89543 21.1046 7 20 7Z" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
              <path d="M16 21V5C16 3.89543 15.1046 3 14 3H10C8.89543 3 8 3.89543 8 5V21" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
            </svg>
          </div>
        </div>
        <h2 className="mt-6 text-center text-3xl font-extrabold text-gray-900">
          Set new password
        </h2>
        <p className="mt-2 text-center text-sm text-gray-600">
          Choose a password for your account
        </p>
      </div>

      <div className="mt-8 sm:mx-auto sm:w-full sm:max-w-md">
        <div className="bg-white py-8 px-4 shadow sm:rounded-lg sm:px-10">
          {formError && <FormAlert className="mb-5">{formError}</FormAlert>}

          <form className="space-y-5" onSubmit={handleSubmit} noValidate>
            <div>
              <Input
                ref={passwordRef}
                label="New password"
                type="password"
                value={password}
                onChange={updateField('password', setPassword)}
                onBlur={handleBlur('password')}
                error={fieldErrors.password}
                autoComplete="new-password"
                required
                fullWidth
                disabled={isLoading}
                startAdornment={<Lock size={18} />}
                aria-describedby="reset-password-requirements"
              />
              <PasswordRequirements
                id="reset-password-requirements"
                password={password}
                confirmation={confirmPassword}
              />
            </div>

            <Input
              ref={confirmPasswordRef}
              label="Confirm new password"
              type="password"
              value={confirmPassword}
              onChange={updateField('passwordConfirmation', setConfirmPassword)}
              onBlur={handleBlur('passwordConfirmation')}
              error={fieldErrors.passwordConfirmation}
              autoComplete="new-password"
              required
              fullWidth
              disabled={isLoading}
              startAdornment={<Lock size={18} />}
            />

            <Button type="submit" fullWidth isLoading={isLoading} className="min-h-[46px]">
              Reset password
            </Button>
          </form>

          <div className="mt-4 text-center">
            <Link to="/login" className="text-sm font-medium text-primary-600 hover:text-primary-500">
              Back to login
            </Link>
          </div>
        </div>
      </div>
    </div>
  );
};
