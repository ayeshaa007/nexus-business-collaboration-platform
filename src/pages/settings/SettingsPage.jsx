import React, { useEffect, useState } from 'react';
import { User, Lock, Bell, Globe, Palette, CreditCard } from 'lucide-react';
import { Card, CardHeader, CardBody } from '../../components/ui/Card';
import { Input } from '../../components/ui/Input';
import { Button } from '../../components/ui/Button';
import { Badge } from '../../components/ui/Badge';
import { Avatar } from '../../components/ui/Avatar';
import { DemoNotice } from '../../components/security/DemoNotice';
import { useAuth } from '../../context/AuthContext';

export const SettingsPage = () => {
  const { user, updateProfile } = useAuth();
  const [form, setForm] = useState({ name: '', bio: '', location: '' });
  const [isSaving, setIsSaving] = useState(false);

  useEffect(() => {
    if (!user) return;

    setForm({
      name: user.name ?? '',
      bio: user.bio ?? '',
      location: user.location ?? '',
    });
  }, [user]);

  if (!user) return null;

  const handleChange = (field) => (event) => {
    setForm((previous) => ({ ...previous, [field]: event.target.value }));
  };

  const handleSave = async () => {
    setIsSaving(true);

    try {
      await updateProfile(user.id, {
        name: form.name,
        bio: form.bio,
        location: form.location,
      });
    } catch {
      // AuthContext surfaces the validation or request error.
    } finally {
      setIsSaving(false);
    }
  };

  const handleCancel = () => {
    setForm({
      name: user.name ?? '',
      bio: user.bio ?? '',
      location: user.location ?? '',
    });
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
            <CardBody className="space-y-6">
              <div className="flex items-center gap-6">
                <Avatar src={user.avatarUrl} alt={user.name} size="xl" />
                <div>
                  <Button variant="outline" size="sm">Change Photo</Button>
                  <p className="mt-2 text-sm text-gray-500">JPG, GIF or PNG. Max size of 800K</p>
                </div>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                <Input
                  label="Full Name"
                  value={form.name}
                  onChange={handleChange('name')}
                />
                <Input label="Email" type="email" value={user.email ?? ''} disabled />
                <Input label="Role" value={user.role} disabled />
                <Input
                  label="Location"
                  value={form.location}
                  onChange={handleChange('location')}
                />
              </div>

              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">Bio</label>
                <textarea
                  className="w-full rounded-md border border-gray-300 shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 p-2.5 text-sm"
                  rows={4}
                  value={form.bio}
                  onChange={handleChange('bio')}
                />
              </div>

              <div className="flex justify-end gap-3">
                <Button variant="outline" onClick={handleCancel} disabled={isSaving}>
                  Cancel
                </Button>
                <Button onClick={handleSave} disabled={isSaving}>
                  {isSaving ? 'Saving…' : 'Save Changes'}
                </Button>
              </div>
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
