import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const read = (relativePath) =>
  readFileSync(new URL(`../${relativePath}`, import.meta.url), 'utf8');

test('application source never hardcodes a local API origin', () => {
  const client = read('src/api/client.js');

  assert.match(client, /import\.meta\.env\.VITE_API_URL/);
  assert.doesNotMatch(client, /localhost|127\.0\.0\.1/);
  assert.match(client, /VITE_API_URL is not configured/);
});

test('local development API origin lives in the development-only env file', () => {
  const devEnv = read('.env.development');

  assert.match(devEnv, /VITE_API_URL=http:\/\/localhost:8000/);
});

test('production builds require an explicit non-loopback API origin', () => {
  const viteConfig = read('vite.config.js');

  assert.match(viteConfig, /VITE_API_URL is required for production builds/);
  assert.match(viteConfig, /must not point at a local development host/);
});

test('API client uses Sanctum bearer tokens without the cookie/CSRF flow', () => {
  const client = read('src/api/client.js');
  const authToken = read('src/api/authToken.js');

  assert.match(client, /readAuthorizationHeader/);
  assert.match(authToken, /Authorization: `Bearer \$\{token\}`/);
  assert.match(authToken, /sessionStorage/);
  assert.doesNotMatch(client, /sanctum\/csrf-cookie/);
  assert.doesNotMatch(client, /X-XSRF-TOKEN/);
  assert.doesNotMatch(client, /credentials:\s*['"]include['"]/);
  assert.match(client, /credentials: 'omit'/);
});

test('expired bearer sessions clear stale auth state after a 401', () => {
  const client = read('src/api/client.js');
  const authContext = read('src/context/AuthContext.jsx');

  assert.match(client, /SESSION_EXPIRED_EVENT = 'nexus:session-expired'/);
  assert.match(client, /notifySessionExpired\(path, response\.status\)/);
  assert.match(authContext, /addEventListener\(SESSION_EXPIRED_EVENT/);
  assert.match(authContext, /Your session has expired\. Please sign in again\./);
});

test('Vercel builds from source with the correct output and SPA fallback', () => {
  const vercel = JSON.parse(read('vercel.json'));

  assert.equal(vercel.framework, 'vite');
  assert.equal(vercel.buildCommand, 'npm run build');
  assert.equal(vercel.outputDirectory, 'dist');
  assert.deepEqual(vercel.rewrites, [{ source: '/(.*)', destination: '/index.html' }]);
});

test('generated build output is ignored by Git', () => {
  const gitignore = read('.gitignore');

  assert.match(gitignore, /^dist\/$/m);
});
