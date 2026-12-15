import React, { useEffect, useRef, useState } from 'react';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { MailCheck, MailX, Loader2 } from 'lucide-react';
import { useAuth } from '../../context/AuthContext';
import { dashboardPathForRole } from '../../utils/roles';
import { emailVerificationErrorMessage } from '../../utils/emailVerification';
import { Card, CardBody } from '../../components/ui/Card';
import { Button } from '../../components/ui/Button';

const PENDING_URL_KEY = 'nexus.pendingEmailVerificationUrl';

export const VerifyEmailPage = () => {
  const [searchParams] = useSearchParams();
  const { user, isLoading, verifyEmail } = useAuth();
  const navigate = useNavigate();
  const [status, setStatus] = useState('idle');
  const [message, setMessage] = useState('');
  const startedRef = useRef(false);
  const verificationUrl = searchParams.get('url');

  useEffect(() => {
    if (isLoading || startedRef.current) return;

    if (!verificationUrl) {
      setStatus('error');
      setMessage('This verification link is incomplete. Request a new email from your dashboard.');
      return;
    }

    if (!user) {
      try {
        sessionStorage.setItem(PENDING_URL_KEY, verificationUrl);
      } catch {
        // Storage can be unavailable in privacy modes; the link still works
        // when opened again after signing in.
      }
      setStatus('error');
      setMessage('Please sign in, then open the verification link from your email again.');
      return;
    }

    startedRef.current = true;
    setStatus('verifying');

    verifyEmail(verificationUrl)
      .then(() => {
        setStatus('success');
        setMessage('Your email address is verified.');
      })
      .catch((error) => {
        setStatus('error');
        setMessage(emailVerificationErrorMessage(error));
      });
  }, [isLoading, user, verificationUrl, verifyEmail]);

  const isSuccess = status === 'success';
  const isVerifying = status === 'verifying' || isLoading;

  return (
    <div className="min-h-screen bg-gray-50 flex flex-col justify-center py-12 sm:px-6 lg:px-8">
      <div className="sm:mx-auto sm:w-full sm:max-w-md">
        <Card>
          <CardBody className="space-y-5 text-center">
            <div className="flex justify-center">
              {isSuccess ? (
                <MailCheck size={40} className="text-green-600" />
              ) : isVerifying ? (
                <Loader2 size={40} className="animate-spin text-primary-600" />
              ) : (
                <MailX size={40} className="text-red-500" />
              )}
            </div>

            <div>
              <h1 className="text-xl font-bold text-gray-900">
                {isSuccess ? 'Email verified' : isVerifying ? 'Verifying your email' : 'Verification problem'}
              </h1>
              <p className="mt-2 text-sm text-gray-600">{message}</p>
            </div>

            {!isVerifying && (
              <Button
                fullWidth
                onClick={() => navigate(isSuccess && user ? dashboardPathForRole(user.role) : '/login')}
              >
                {isSuccess ? 'Go to dashboard' : 'Back to sign in'}
              </Button>
            )}

            {!isSuccess && !isVerifying && (
              <p className="text-xs text-gray-500">
                You can request a new verification email from your dashboard after signing in.
              </p>
            )}

            <p className="text-xs text-gray-400">
              <Link to="/login" className="hover:text-primary-600">
                Return to sign in
              </Link>
            </p>
          </CardBody>
        </Card>
      </div>
    </div>
  );
};
