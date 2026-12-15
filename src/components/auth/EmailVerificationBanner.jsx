import React, { useState } from 'react';
import { MailWarning, Send } from 'lucide-react';
import { useAuth } from '../../context/AuthContext';
import { isEmailVerificationPending } from '../../utils/emailVerification';
import { Button } from '../ui/Button';

export const EmailVerificationBanner = () => {
  const { user, resendVerificationEmail } = useAuth();
  const [isSending, setIsSending] = useState(false);
  const [sent, setSent] = useState(false);

  if (!isEmailVerificationPending(user)) return null;

  const handleResend = async () => {
    setIsSending(true);
    try {
      await resendVerificationEmail();
      setSent(true);
    } catch {
      // AuthContext already surfaces the error toast.
    } finally {
      setIsSending(false);
    }
  };

  return (
    <div className="mb-4 flex flex-col gap-3 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 sm:flex-row sm:items-center sm:justify-between">
      <div className="flex items-start gap-2">
        <MailWarning size={18} className="mt-0.5 flex-shrink-0 text-amber-600" />
        <div>
          <p className="font-semibold">Please verify your email address</p>
          <p className="text-xs text-amber-800">
            Deals, meetings, documents, messaging and payments are unavailable until your email
            address is verified.
          </p>
          {sent && (
            <p className="mt-1 text-xs font-medium text-amber-900">
              Verification email sent. Check your inbox.
            </p>
          )}
        </div>
      </div>
      <Button
        variant="outline"
        size="sm"
        onClick={handleResend}
        isLoading={isSending}
        leftIcon={<Send size={14} />}
      >
        Resend email
      </Button>
    </div>
  );
};
