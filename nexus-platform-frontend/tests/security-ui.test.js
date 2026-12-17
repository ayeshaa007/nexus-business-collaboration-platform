import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const read = (relativePath) =>
  readFileSync(new URL(`../src/${relativePath}`, import.meta.url), 'utf8');

const securityPage = read('pages/security/SecurityPage.jsx');
const settingsPage = read('pages/settings/SettingsPage.jsx');
const twoFactorModal = read('components/security/TwoFactorModal.jsx');
const demoNotice = read('components/security/DemoNotice.jsx');
const loginPage = read('pages/auth/LoginPage.jsx');
const videoCall = read('components/videocall/VideoCall.jsx');
const apiClient = read('api/client.js');

test('security controls are labelled as a non-functional demo', () => {
  assert.match(demoNotice, /Demo — Not functional/);
  assert.match(securityPage, /DemoNotice/);
  assert.match(settingsPage, /DemoNotice/);
});

test('security page no longer fakes password success or active sessions', () => {
  assert.doesNotMatch(securityPage, /Password updated successfully/);
  assert.doesNotMatch(securityPage, /192\.168\.1\.1/);
  assert.doesNotMatch(securityPage, /Safari on iPhone/);
  assert.doesNotMatch(securityPage, /Firefox on Mac/);
  assert.doesNotMatch(securityPage, /2FA is active/);
});

test('two-factor UI does not accept or advertise a mock OTP', () => {
  assert.doesNotMatch(twoFactorModal, /123456/);
  assert.doesNotMatch(twoFactorModal, /DEMO_OTP/);
  assert.doesNotMatch(twoFactorModal, /onVerify/);
  assert.match(twoFactorModal, /not available in this build/);
});

test('demo credentials are gated behind the development-only flag', () => {
  assert.match(loginPage, /import\.meta\.env\.DEV/);

  const gate = loginPage.indexOf('import.meta.env.DEV');
  const credential = loginPage.indexOf('sarah@techwave.io');

  assert.ok(gate !== -1, 'the production build gate must exist');
  assert.ok(credential > gate, 'demo credentials must sit inside the DEV-only block');
});

test('video call polls handle 429s with server-aware backoff', () => {
  assert.match(videoCall, /pollError\.status === 429/);
  assert.match(videoCall, /heartbeatError\.status === 429/);
  assert.match(videoCall, /computeRetryDelayMs/);
  assert.match(apiClient, /retryAfter/);
  assert.match(apiClient, /Retry-After/);
});
