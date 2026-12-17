import React, { useState } from 'react';
import {
  Shield, Lock, Smartphone, Eye, EyeOff, CheckCircle, AlertCircle,
  Key, Activity, Globe,
} from 'lucide-react';
import { Card, CardBody, CardHeader } from '../../components/ui/Card';
import { Button } from '../../components/ui/Button';
import { Badge } from '../../components/ui/Badge';
import { DemoNotice } from '../../components/security/DemoNotice';
import { PasswordStrengthMeter } from '../../components/security/PasswordStrengthMeter';
import { useAuth } from '../../context/AuthContext';

export const SecurityPage = () => {
  const { user } = useAuth();
  const [showPasswords, setShowPasswords] = useState({ current: false, new: false, confirm: false });

  const toggleShow = (k) => setShowPasswords((p) => ({ ...p, [k]: !p[k] }));

  // Role-based permissions table
  const permissions = user?.role === 'investor'
    ? [
        { feature: 'View Startups', access: true },
        { feature: 'Send Collaboration Requests', access: true },
        { feature: 'Access Deal Flow', access: true },
        { feature: 'Document Chamber (full)', access: true },
        { feature: 'View Investor Wallets', access: true },
        { feature: 'Manage Team Members', access: false },
        { feature: 'Receive Funding Requests', access: false },
      ]
    : [
        { feature: 'View Investors', access: true },
        { feature: 'Receive Collaboration Requests', access: true },
        { feature: 'Upload Documents', access: true },
        { feature: 'Document Chamber (read)', access: true },
        { feature: 'Manage Startup Profile', access: true },
        { feature: 'Send Funding Requests', access: true },
        { feature: 'Access Deal Analytics', access: false },
      ];

  return (
    <div className="space-y-6 animate-fade-in">
      {/* Header */}
      <div>
        <h1 className="text-2xl font-bold text-gray-900">Security & Access</h1>
        <p className="text-gray-600">Manage your account security, 2FA, and role-based access</p>
      </div>

      <DemoNotice>
        Password changes, two-factor authentication and session management are not implemented in
        this build. The controls below are previews only — they do not change your account.
      </DemoNotice>

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {/* Password section */}
        <Card>
          <CardHeader>
            <div className="flex items-center justify-between gap-2">
              <div className="flex items-center gap-2">
                <Lock size={18} className="text-primary-600" />
                <h2 className="text-lg font-semibold text-gray-900">Change Password</h2>
              </div>
              <Badge variant="gray" size="sm">Not functional</Badge>
            </div>
          </CardHeader>
          <CardBody className="space-y-4">
            <DemoNotice>
              Password changes are unavailable. This form is a preview and does not call the API.
            </DemoNotice>

            {[
              { key: 'current', label: 'Current Password' },
              { key: 'new', label: 'New Password' },
              { key: 'confirm', label: 'Confirm New Password' },
            ].map(({ key, label }) => (
              <div key={key}>
                <label className="block text-sm font-medium text-gray-700 mb-1">{label}</label>
                <div className="relative">
                  <input
                    type={showPasswords[key] ? 'text' : 'password'}
                    className="w-full border border-gray-300 rounded-lg px-3 py-2 pr-10 text-sm focus:outline-none focus:border-primary-500 disabled:bg-gray-50 disabled:text-gray-400"
                    placeholder="••••••••"
                    defaultValue=""
                    disabled
                  />
                  <button
                    type="button"
                    onClick={() => toggleShow(key)}
                    disabled
                    className="absolute right-3 top-1/2 -translate-y-1/2 text-gray-300"
                  >
                    {showPasswords[key] ? <EyeOff size={16} /> : <Eye size={16} />}
                  </button>
                </div>
                {key === 'new' && <PasswordStrengthMeter password="" />}
              </div>
            ))}

            <Button disabled leftIcon={<Key size={15} />}>
              Update Password
            </Button>
          </CardBody>
        </Card>

        {/* 2FA section */}
        <Card>
          <CardHeader>
            <div className="flex items-center justify-between gap-2">
              <div className="flex items-center gap-2">
                <Smartphone size={18} className="text-primary-600" />
                <h2 className="text-lg font-semibold text-gray-900">Two-Factor Authentication</h2>
              </div>
              <Badge variant="gray" size="sm">Not functional</Badge>
            </div>
          </CardHeader>
          <CardBody className="space-y-4">
            <div className="flex items-center justify-between p-4 border rounded-xl bg-gray-50">
              <div>
                <p className="text-sm font-medium text-gray-900">2FA Status</p>
                <p className="text-xs text-gray-500 mt-0.5">
                  Two-factor authentication is not available in this build.
                </p>
              </div>
              <Badge variant="gray">Unavailable</Badge>
            </div>

            <DemoNotice>
              No verification codes are issued or checked here. 2FA does not protect this account.
            </DemoNotice>

            <Button disabled leftIcon={<Shield size={15} />}>
              Enable 2FA
            </Button>

            <div className="pt-2 border-t border-gray-100">
              <p className="text-xs font-semibold text-gray-500 uppercase mb-2">Backup Options</p>
              {[
                { label: 'Authenticator App' },
                { label: 'SMS' },
                { label: 'Backup Codes' },
              ].map((opt) => (
                <div key={opt.label} className="flex items-center justify-between py-2">
                  <span className="text-sm text-gray-700">{opt.label}</span>
                  <Badge variant="gray" size="sm">Unavailable</Badge>
                </div>
              ))}
            </div>
          </CardBody>
        </Card>

        {/* Active sessions */}
        <Card>
          <CardHeader>
            <div className="flex items-center justify-between gap-2">
              <div className="flex items-center gap-2">
                <Activity size={18} className="text-primary-600" />
                <h2 className="text-lg font-semibold text-gray-900">Active Sessions</h2>
              </div>
              <Badge variant="gray" size="sm">Not functional</Badge>
            </div>
          </CardHeader>
          <CardBody className="space-y-3">
            <DemoNotice>
              Session listing and revocation are not implemented. No real session data is shown.
            </DemoNotice>
            <div className="flex items-center gap-3 p-4 rounded-xl border border-dashed border-gray-200 bg-gray-50 text-gray-500">
              <Globe size={18} className="flex-shrink-0 text-gray-400" />
              <p className="text-sm">
                Device and session information will appear here once session management is
                implemented.
              </p>
            </div>
          </CardBody>
        </Card>

        {/* Role-based access */}
        <Card>
          <CardHeader>
            <div className="flex items-center justify-between">
              <div className="flex items-center gap-2">
                <Shield size={18} className="text-primary-600" />
                <h2 className="text-lg font-semibold text-gray-900">Role-Based Access</h2>
              </div>
              <Badge variant="primary" size="sm">
                {user?.role?.charAt(0).toUpperCase() + user?.role?.slice(1) || 'User'}
              </Badge>
            </div>
          </CardHeader>
          <CardBody>
            <p className="text-sm text-gray-500 mb-4">
              Permissions available for your <strong className="text-gray-700">{user?.role}</strong> role:
            </p>
            <div className="space-y-2">
              {permissions.map(({ feature, access }) => (
                <div key={feature} className="flex items-center justify-between py-1.5 border-b border-gray-100 last:border-0">
                  <span className="text-sm text-gray-700">{feature}</span>
                  {access ? (
                    <CheckCircle size={16} className="text-green-500" />
                  ) : (
                    <AlertCircle size={16} className="text-gray-300" />
                  )}
                </div>
              ))}
            </div>
          </CardBody>
        </Card>
      </div>
    </div>
  );
};
