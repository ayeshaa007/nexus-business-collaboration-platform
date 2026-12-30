import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const read = (relativePath) =>
  readFileSync(new URL(`../src/${relativePath}`, import.meta.url), 'utf8');

test('bearer token helpers store, read, and clear the token in sessionStorage', async () => {
  const store = new Map();

  globalThis.sessionStorage = {
    getItem: (key) => (store.has(key) ? store.get(key) : null),
    setItem: (key, value) => store.set(key, String(value)),
    removeItem: (key) => store.delete(key),
  };

  const {
    AUTH_TOKEN_STORAGE_KEY,
    clearAuthToken,
    readAuthToken,
    readAuthorizationHeader,
    saveAuthToken,
  } = await import('../src/api/authToken.js');

  clearAuthToken();
  assert.equal(readAuthToken(), null);
  assert.deepEqual(readAuthorizationHeader(), {});

  saveAuthToken('token-123');
  assert.equal(store.get(AUTH_TOKEN_STORAGE_KEY), 'token-123');
  assert.equal(readAuthToken(), 'token-123');
  assert.deepEqual(readAuthorizationHeader(), { Authorization: 'Bearer token-123' });

  saveAuthToken('');
  assert.equal(readAuthToken(), null);

  saveAuthToken('token-456');
  clearAuthToken();
  assert.equal(readAuthToken(), null);

  delete globalThis.sessionStorage;
});

test('bearer token helpers tolerate unavailable storage', async () => {
  globalThis.sessionStorage = {
    getItem: () => {
      throw new Error('storage blocked');
    },
    setItem: () => {
      throw new Error('storage blocked');
    },
    removeItem: () => {
      throw new Error('storage blocked');
    },
  };

  const { clearAuthToken, readAuthToken, readAuthorizationHeader, saveAuthToken } = await import(
    '../src/api/authToken.js'
  );

  assert.equal(readAuthToken(), null);
  assert.deepEqual(readAuthorizationHeader(), {});
  assert.doesNotThrow(() => saveAuthToken('token-123'));
  assert.doesNotThrow(() => clearAuthToken());

  delete globalThis.sessionStorage;
});

test('every API transport sends the bearer token and never cookies', () => {
  const client = read('api/client.js');

  const bearerSpreads = client.match(/\.\.\.readAuthorizationHeader\(\)/g) ?? [];
  assert.ok(bearerSpreads.length >= 3, 'request, absolute request, and download must send the token');
  assert.doesNotMatch(client, /credentials:\s*['"]include['"]/);
  assert.doesNotMatch(client, /XSRF-TOKEN|X-XSRF-TOKEN/);
  assert.doesNotMatch(client, /sanctum\/csrf-cookie/);
});

test('auth context persists the login/register token and clears it on logout and 401', () => {
  const authContext = read('context/AuthContext.jsx');

  assert.match(authContext, /import \{ clearAuthToken, readAuthToken, saveAuthToken \} from '\.\.\/api\/authToken'/);
  assert.match(authContext, /saveAuthToken\(payload\.token\)/);
  assert.match(authContext, /normalizeUser\(payload\.user\)/);
  assert.match(authContext, /clearAuthToken\(\)/);
  assert.match(authContext, /readAuthToken\(\)/);
  assert.doesNotMatch(authContext, /HttpOnly cookie/);
});

test('auth API keeps the existing endpoint contract for bearer requests', () => {
  const authApi = read('api/auth.js');

  assert.match(authApi, /register: \(payload\) => api\.post\('\/auth\/register', payload\)/);
  assert.match(authApi, /login: \(payload\) => api\.post\('\/auth\/login', payload\)/);
  assert.match(authApi, /logout: \(\) => api\.post\('\/auth\/logout'\)/);
  assert.match(authApi, /me: \(\) => api\.get\('\/auth\/me'\)/);
  assert.match(authApi, /verifyEmail: \(signedUrl\) => api\.getAbsolute\(signedUrl\)/);
});

test('API client retries transient network failures only for safe requests', async () => {
  const { fetchWithNetworkRetry, shouldRetryNetworkFailure } = await import(
    '../src/api/networkRetry.js'
  );

  assert.equal(shouldRetryNetworkFailure('/deals', 'GET'), true);
  assert.equal(shouldRetryNetworkFailure('/auth/login', 'POST'), true);
  assert.equal(shouldRetryNetworkFailure('/auth/register', 'POST'), true);
  assert.equal(shouldRetryNetworkFailure('/deals', 'POST'), false);
  assert.equal(shouldRetryNetworkFailure('/deals/1', 'PATCH'), false);
  assert.equal(shouldRetryNetworkFailure('/deals/1', 'DELETE'), false);

  const attempts = [];
  const fetchImpl = async () => {
    attempts.push('attempt');
    if (attempts.length === 1) throw new TypeError('Failed to fetch');
    return { ok: true, status: 204 };
  };
  const response = await fetchWithNetworkRetry(
    'https://api.example.test/auth/register',
    { method: 'POST' },
    { path: '/auth/register', method: 'POST', fetchImpl, sleep: async () => {} },
  );

  assert.equal(response.status, 204);
  assert.equal(attempts.length, 2);
});

test('API client does not retry unsafe writes and retries only once', async () => {
  const { fetchWithNetworkRetry } = await import('../src/api/networkRetry.js');

  let unsafeCalls = 0;
  await assert.rejects(
    fetchWithNetworkRetry(
      'https://api.example.test/deals',
      { method: 'POST' },
      {
        path: '/deals',
        method: 'POST',
        fetchImpl: async () => {
          unsafeCalls += 1;
          throw new TypeError('Failed to fetch');
        },
        sleep: async () => {},
      },
    ),
    TypeError,
  );
  assert.equal(unsafeCalls, 1);

  let safeCalls = 0;
  await assert.rejects(
    fetchWithNetworkRetry(
      'https://api.example.test/deals',
      { method: 'GET' },
      {
        path: '/deals',
        method: 'GET',
        fetchImpl: async () => {
          safeCalls += 1;
          throw new TypeError('Failed to fetch');
        },
        sleep: async () => {},
      },
    ),
    TypeError,
  );
  assert.equal(safeCalls, 2);
});
