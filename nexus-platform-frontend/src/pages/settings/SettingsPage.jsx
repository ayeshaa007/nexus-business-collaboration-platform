import React, { useEffect, useRef, useState } from 'react';
import { User, Lock, Bell, Globe, Palette, CreditCard } from 'lucide-react';
import { Card, CardHeader, CardBody } from '../../components/ui/Card';
import { Input } from '../../components/ui/Input';
import { Textarea } from '../../components/ui/Textarea';
import { Button } from '../../components/ui/Button';
import { Badge } from '../../components/ui/Badge';
import { Avatar } from '../../components/ui/Avatar';
import { FormAlert } from '../../components/ui/FormAlert';
import { DemoNotice } from '../../components/security/DemoNotice';
import { useAuth } from '../../context/AuthContext';
import {
  apiErrorMessage,
  normalizeFieldErrors,
  validateProfileForm,
} from '../../utils/validation';

const formFromUser = (user) => ({
  name: user?.name ?? '',
  bio: user?.bio ?? '',
  location: user?.location ?? '',
});

export const SettingsPage = () => {
  const { user, updateProfile } = useAuth();
  const [form, setForm] = useState(() => formFromUser(user));
  const [fieldErrors, setFieldErrors] = useState({});
  const [formError, setFormError] = useState('');
  const [success, setSuccess] = useState('');
  const [isSaving, setIsSaving] = useState(false);
  const nameRef = useRef(null);
  const locationRef = useRef(null);
  const bioRef = useRef(null);

  useEffect(() => {
    if (!user) return;

    setForm(formFromUser(user));
    setFieldErrors({});
    setFormError('');
    setSuccess('');
  }, [user]);

  if (!user) return null;

  const handleChange = (field) => (event) => {
    const value = event.target.value;
    setForm((previous) => ({ ...previous, [field]: value }));
    setFieldErrors((previous) => ({ ...previous, [field]: undefined }));
    setFormError('');
    setSuccess('');
  };

  const handleBlur = (field) => () => {
    const message = validateProfileForm(form)[field] || '';
    setFieldErrors((previous) => ({ ...previous, [field]: message || undefined }));
  };

  const handleSave = async (event) => {
    event.preventDefault();
    setFormError('');
    setSuccess('');

    const validationErrors = validateProfileForm(form);
    setFieldErrors(validationErrors);

    if (Object.keys(validationErrors).length > 0) {
      const focusOrder = [
        ['name', nameRef],
        ['location', locationRef],
        ['bio', bioRef],
      ];
      const firstInvalid = focusOrder.find(([field]) => validationErrors[field]);
      firstInvalid?.[1].current?.focus();
      return;
    }

    setIsSaving(true);

    try {
      await updateProfile(user.id, {
        name: form.name.trim(),
        bio: form.bio.trim(),
        location: form.location.trim(),
      });
      setSuccess('Profile updated successfully.');
    } catch (error) {
      const serverErrors = normalizeFieldErrors(error);
      const nextFieldErrors = {};
      let otherError = '';

      Object.entries(serverErrors).forEach(([field, message]) => {
        if (['name', 'bio', 'location'].includes(field)) {
          nextFieldErrors[field] = message;
        } else if (!otherError) {
          otherError = message;
        }
      });

      setFieldErrors(nextFieldErrors);
      if (otherError) {
        setFormError(otherError);
      } else if (Object.keys(nextFieldErrors).length === 0) {
        setFormError(apiErrorMessage(error, 'Unable to update your profile. Please try again.'));
      }
    } finally {
      setIsSaving(false);
    }
  };

  const handleCancel = () => {
    setForm(formFromUser(user));
    setFieldErrors({});
    setFormError('');
    setSuccess('');
  };

  const navItems = [
    { icon: <User size={18} />, label: 'Profile', active: true },
    { icon: <Lock size={18} />, label: 'Security', active: false },
    { icon: <Bell size={18} />, label: 'Notifications', active: false },
    { icon: <Globe size={18} />, label: 'Language', active: false },
    { icon: <Palette size={18} />, label: 'Appearance', active: false },
    { icon: <CreditCard size={18} />, label: 'Billing', active: false },
  ];

  return (
    <div className="space-y-6 animate-fade-in">
      <div>
        <h1 className="text-2xl font-bold text-gray-900">Settings</h1>
        <p className="text-gray-600">Manage your account preferences and settings</p>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-4 gap-6">
        {/* Settings navigation */}
        <Card className="lg:col-span-1">
          <CardBody className="p-2">
            <nav className="space-y-1">
              {navItems.map((item) => (
                <button
                  key={item.label}
                  type="button"
                  className={`flex items-center w-full px-3 py-2 text-sm font-medium rounded-md transition-colors ${
                    item.active
                      ? 'text-primary-700 bg-primary-50'
                      : 'text-gray-700 hover:bg-gray-50'
                  }`}
                >
                  <span className="mr-3">{item.icon}</span>
                  {item.label}
                </button>
              ))}
            </nav>
          </CardBody>
        </Card>

        {/* Main settings content */}
        <div className="lg:col-span-3 space-y-6">
          {/* Profile Settings */}
          <Card>
            <CardHeader>
              <h2 className="text-lg font-medium text-gray-900">Profile Settings</h2>
            </CardHeader>
            <CardBody>
              <form className="space-y-6" onSubmit={handleSave} noValidate>
                <div className="flex items-center gap-6">
                  <Avatar src={user.avatarUrl} alt={user.name} size="xl" />
                  <div>
                    <Button type="button" variant="outline" size="sm" disabled>
                      Change Photo
                    </Button>
                    <p className="mt-2 text-sm text-gray-500">
                      Photo uploads are not available in this build.
                    </p>
                  </div>
                </div>

                {formError && <FormAlert>{formError}</FormAlert>}
                {success && (
                  <FormAlert variant="success" title="Saved">
                    {success}
                  </FormAlert>
                )}

                <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                  <Input
                    ref={nameRef}
                    label="Full Name"
                    value={form.name}
                    onChange={handleChange('name')}
                    onBlur={handleBlur('name')}
                    error={fieldErrors.name}
                    maxLength={255}
                    autoComplete="name"
                    required
                    fullWidth
                    disabled={isSaving}
                  />
                  <Input
                    label="Email"
                    type="email"
                    value={user.email ?? ''}
                    disabled
                    fullWidth
                  />
                  <Input label="Role" value={user.role} disabled fullWidth />
                  <Input
                    ref={locationRef}
                    label="Location"
                    value={form.location}
                    onChange={handleChange('location')}
                    onBlur={handleBlur('location')}
                    error={fieldErrors.location}
                    maxLength={255}
                    autoComplete="address-level2"
                    fullWidth
                    disabled={isSaving}
                  />
                </div>

                <Textarea
                  ref={bioRef}
                  label="Bio"
                  rows={4}
                  maxLength={2000}
                  value={form.bio}
                  onChange={handleChange('bio')}
                  onBlur={handleBlur('bio')}
                  error={fieldErrors.bio}
                  helperText={`${form.bio.length}/2000 characters`}
                  fullWidth
                  disabled={isSaving}
                />

                <div className="flex justify-end gap-3">
                  <Button
                    type="button"
                    variant="outline"
                    onClick={handleCancel}
                    disabled={isSaving}
                  >
                    Cancel
                  </Button>
                  <Button type="submit" isLoading={isSaving}>
                    {isSaving ? 'Saving…' : 'Save Changes'}
                  </Button>
                </div>
              </form>
            </CardBody>
          </Card>

          {/* Security Settings */}
          <Card>
            <CardHeader>
              <h2 className="text-lg font-medium text-gray-900">Security Settings</h2>
            </CardHeader>
            <CardBody className="space-y-6">
              <DemoNotice>
                Two-factor authentication and password changes are not implemented in this build.
                These controls are previews only and do not change your account.
              </DemoNotice>

              <div>
                <h3 className="text-sm font-medium text-gray-900 mb-4">
                  Two-Factor Authentication
                </h3>
                <div className="flex items-center justify-between">
                  <div>
                    <p className="text-sm text-gray-600">
                      Add an extra layer of security to your account
                    </p>
                    <Badge variant="gray" className="mt-1">Not functional</Badge>
                  </div>
                  <Button variant="outline" disabled>Enable</Button>
                </div>
              </div>

              <div className="pt-6 border-t border-gray-200">
                <h3 className="text-sm font-medium text-gray-900 mb-4">Change Password</h3>
                <div className="space-y-4">
                  <Input label="Current Password" type="password" disabled />
                  <Input label="New Password" type="password" disabled />
                  <Input label="Confirm New Password" type="password" disabled />
                  <div className="flex justify-end">
                    <Button disabled>Update Password</Button>
                  </div>
                </div>
              </div>
            </CardBody>
          </Card>
        </div>
      </div>
    </div>
  );
};
