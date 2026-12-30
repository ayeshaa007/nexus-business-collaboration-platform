// Transient failures before an HTTP response reaches the browser (for example a
// failed CORS preflight caused by an edge 5xx response) surface as a rejected
// fetch. Retry once for safe requests and the public credential-exchange
// endpoints, where repeating the request cannot duplicate a user action.
export const TRANSIENT_RETRY_DELAY_MS = 750;

const SAFE_RETRY_METHODS = new Set(['GET', 'HEAD', 'OPTIONS']);
const SAFE_RETRY_POST_PATHS = new Set(['/auth/login', '/auth/register']);

export const shouldRetryNetworkFailure = (path, method = 'GET') => {
  const normalizedMethod = String(method).toUpperCase();

  if (SAFE_RETRY_METHODS.has(normalizedMethod)) {
    return true;
  }

  return normalizedMethod === 'POST' && SAFE_RETRY_POST_PATHS.has(path);
};

const wait = (delayMs) =>
  new Promise((resolve) => {
    setTimeout(resolve, delayMs);
  });

export async function fetchWithNetworkRetry(
  url,
  options,
  { path, method = options?.method ?? 'GET', fetchImpl = fetch, sleep = wait, delayMs = TRANSIENT_RETRY_DELAY_MS } = {},
) {
  try {
    return await fetchImpl(url, options);
  } catch (error) {
    if (!shouldRetryNetworkFailure(path, method)) {
      throw error;
    }

    await sleep(delayMs);
    return fetchImpl(url, options);
  }
}
