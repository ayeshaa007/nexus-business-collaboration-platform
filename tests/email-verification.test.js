import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import {
  isEmailVerified,
  isEmailVerificationPending,
  emailVerificationErrorMessage,
} from '../src/utils/emailVerification.js';

const read = (relativePath) =>
  readFileSync(new URL(`../src/${relativePath}`, import.meta.url), 'utf8');

test('verified and pending states are derived from the backend flag', () => {
  assert.equal(isEmailVerified({ emailVerified: true }), true);
  assert.equal(isEmailVerified({ emailVerified: false }), false);
  assert.equal(isEmailVerified(null), false);

  assert.equal(isEmailVerificationPending({ emailVerified: false }), true);
  assert.equal(isEmailVerificationPending({ emailVerified: true }), false);
  assert.equal(isEmailVerificationPending(null), false);
});

test('verification errors have honest, actionable messages', () => {
  assert.match(emailVerificationErrorMessage({ status: 401 }), /sign in/i);
  assert.match(emailVerificationErrorMessage({ status: 403 }), /invalid or has expired/i);
  assert.match(emailVerificationErrorMessage({ status: 0 }), /reach the server/i);
  assert.equal(emailVerificationErrorMessage({ status: 500, message: 'Server error' }), 'Server error');
});

test('the authenticated verification endpoints and absolute request helper exist', () => {
  const authApi = read('api/auth.js');
  const client = read('api/client.js');

  assert.match(authApi, /verifyEmail/);
  assert.match(authApi, /resendVerificationEmail/);
  assert.match(authApi, /auth\/email\/verification-notification/);
  assert.match(client, /getAbsolute/);
});

test('the verification page is routed and refreshes the authenticated user', () => {
  const app = read('App.jsx');
  const authContext = read('context/AuthContext.jsx');
  const page = read('pages/auth/VerifyEmailPage.jsx');

  assert.match(app, /VerifyEmailPage/);
  assert.match(app, /path="\/verify-email"/);
  assert.match(authContext, /verifyEmail/);
  assert.match(authContext, /authApi\.me\(\)/);
  assert.match(page, /verifyEmail\(verificationUrl\)/);
  assert.match(page, /emailVerificationErrorMessage/);
});

test('the dashboard shows a resend banner for unverified accounts', () => {
  const layout = read('components/layout/DashboardLayout.jsx');
  const banner = read('components/auth/EmailVerificationBanner.jsx');

  assert.match(layout, /EmailVerificationBanner/);
  assert.match(banner, /resendVerificationEmail/);
  assert.match(banner, /isEmailVerificationPending/);
  assert.match(banner, /Resend email/);
});

test('sign-in resumes a verification link that was opened while signed out', () => {
  const loginPage = read('pages/auth/LoginPage.jsx');
  const verifyPage = read('pages/auth/VerifyEmailPage.jsx');

  assert.match(loginPage, /pendingEmailVerificationUrl/);
  assert.match(loginPage, /\/verify-email\?url=/);
  assert.match(verifyPage, /sessionStorage\.setItem/);
});
