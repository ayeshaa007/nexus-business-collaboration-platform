import test from 'node:test';
import assert from 'node:assert/strict';
import {
  computeRetryDelayMs,
  DEFAULT_RETRY_DELAY_MS,
  MAX_RETRY_DELAY_MS,
} from '../src/utils/rateLimit.js';

test('non-429 errors are not treated as throttling', () => {
  assert.equal(computeRetryDelayMs({ status: 500 }, 1), null);
  assert.equal(computeRetryDelayMs(null, 1), null);
});

test('a 429 without Retry-After uses exponential backoff', () => {
  assert.equal(computeRetryDelayMs({ status: 429 }, 1), DEFAULT_RETRY_DELAY_MS);
  assert.equal(computeRetryDelayMs({ status: 429 }, 2), DEFAULT_RETRY_DELAY_MS * 2);
  assert.equal(computeRetryDelayMs({ status: 429 }, 3), DEFAULT_RETRY_DELAY_MS * 4);
});

test('the server Retry-After value is honoured when it is longer', () => {
  assert.equal(computeRetryDelayMs({ status: 429, retryAfter: 5 }, 1), 5000);
  assert.equal(computeRetryDelayMs({ status: 429, retryAfter: '3' }, 1), 3000);
});

test('backoff wins when it is longer than a tiny Retry-After', () => {
  assert.equal(computeRetryDelayMs({ status: 429, retryAfter: 0.1 }, 3), 8000);
});

test('invalid Retry-After values fall back to exponential backoff', () => {
  assert.equal(computeRetryDelayMs({ status: 429, retryAfter: '-4' }, 2), 4000);
  assert.equal(computeRetryDelayMs({ status: 429, retryAfter: 'soon' }, 2), 4000);
});

test('retry delays are capped at the maximum', () => {
  assert.equal(
    computeRetryDelayMs({ status: 429, retryAfter: 9999 }, 10, { maxMs: 5000 }),
    5000,
  );
  assert.equal(computeRetryDelayMs({ status: 429 }, 20), MAX_RETRY_DELAY_MS);
});
