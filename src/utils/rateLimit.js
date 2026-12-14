/**
 * Retry helpers for HTTP 429 (Too Many Requests) responses.
 *
 * The API returns a `Retry-After` header and a `meta.retry_after` value (in
 * seconds). Callers should honour that delay, then fall back to exponential
 * backoff so a throttled client slows down instead of hammering the endpoint.
 */

export const DEFAULT_RETRY_DELAY_MS = 2000;
export const MAX_RETRY_DELAY_MS = 30000;

function retryAfterMs(error) {
  if (!error || error.retryAfter === null || error.retryAfter === undefined) {
    return 0;
  }

  const seconds = Number(error.retryAfter);

  if (!Number.isFinite(seconds) || seconds <= 0) {
    return 0;
  }

  return seconds * 1000;
}

/**
 * Compute how long to wait before retrying a failed request.
 *
 * @param {Error & { status?: number, retryAfter?: number|string|null }} error
 * @param {number} attempt 1-based count of consecutive throttled responses.
 * @param {{ baseMs?: number, maxMs?: number }} options
 * @returns {number|null} delay in milliseconds, or null when not throttled.
 */
export function computeRetryDelayMs(
  error,
  attempt = 1,
  { baseMs = DEFAULT_RETRY_DELAY_MS, maxMs = MAX_RETRY_DELAY_MS } = {},
) {
  if (!error || error.status !== 429) {
    return null;
  }

  const safeAttempt = Math.max(1, Number(attempt) || 1);
  const exponential = Math.min(maxMs, baseMs * 2 ** (safeAttempt - 1));
  const fromServer = Math.min(maxMs, retryAfterMs(error));

  return Math.max(exponential, fromServer);
}
