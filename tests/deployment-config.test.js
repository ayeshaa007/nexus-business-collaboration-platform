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

test('Sanctum cookie handling is preserved', () => {
  const client = read('src/api/client.js');

  assert.match(client, /credentials: 'include'/);
  assert.match(client, /sanctum\/csrf-cookie/);
  assert.match(client, /X-XSRF-TOKEN/);
});

test('Vercel builds from source with the correct output and SPA fallback', () => {
  const vercel = JSON.parse(read('vercel.json'));

  assert.equal(vercel.buildCommand, 'npm run build');
  assert.equal(vercel.outputDirectory, 'dist');
  assert.deepEqual(vercel.rewrites, [{ source: '/(.*)', destination: '/index.html' }]);
});

test('generated build output is ignored by Git', () => {
  const gitignore = read('.gitignore');

  assert.match(gitignore, /^dist\/$/m);
});
