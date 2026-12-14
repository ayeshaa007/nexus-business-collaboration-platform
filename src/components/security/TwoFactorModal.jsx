import React from 'react';
import { Shield, X } from 'lucide-react';
import { Button } from '../ui/Button';
import { DemoNotice } from './DemoNotice';

/**
 * Two-factor authentication is not implemented. This modal intentionally
 * cannot verify a code or change the account state; it only explains the gap.
 */
export const TwoFactorModal = ({ onClose }) => (
  <div className="fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4">
    <div className="bg-white rounded-2xl shadow-2xl w-full max-w-sm">
      <div className="flex items-center justify-between px-5 py-4 border-b border-gray-200">
        <div className="flex items-center gap-2">
          <Shield size={18} className="text-primary-600" />
          <h3 className="text-lg font-semibold text-gray-900">Two-Factor Authentication</h3>
        </div>
        <button onClick={onClose} className="p-1 hover:bg-gray-100 rounded-full" aria-label="Close">
          <X size={18} />
        </button>
      </div>

      <div className="p-6 space-y-5">
        <DemoNotice>
          Two-factor authentication is not available in this build. No verification codes are
          issued or checked, so this control does not protect your account.
        </DemoNotice>

        <Button fullWidth onClick={onClose}>
          Close
        </Button>
      </div>
    </div>
  </div>
);
