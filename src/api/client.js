const API_BASE_URL = (import.meta.env.VITE_API_URL || 'http://localhost:8000').replace(/\/+$/, '');
const API_PREFIX = '/api/v1';

export class ApiError extends Error {
  constructor(message, status = 0, errors = {}) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.errors = errors;
  }
}

let csrfRequest = null;

function readCookie(name) {
  if (typeof document === 'undefined') return null;

  const prefix = `${name}=`;
  const entry = document.cookie
    .split('; ')
    .find((cookie) => cookie.startsWith(prefix));

  return entry ? decodeURIComponent(entry.slice(prefix.length)) : null;
}

async function ensureCsrfCookie() {
  if (csrfRequest) return csrfRequest;

  csrfRequest = fetch(`${API_BASE_URL}/sanctum/csrf-cookie`, {
    method: 'GET',
    credentials: 'include',
    headers: { Accept: 'application/json' },
  })
    .then((response) => {
      if (!response.ok) {
        throw new ApiError('Unable to initialize a secure session.', response.status);
      }
    })
    .catch((error) => {
      csrfRequest = null;
      if (error instanceof ApiError) throw error;
      throw new ApiError('Unable to reach the server. Please try again.', 0);
    });

  return csrfRequest;
}

async function send(path, { method = 'GET', body, retryOnCsrfFailure = true } = {}) {
  const upperMethod = method.toUpperCase();
  const isWrite = !['GET', 'HEAD', 'OPTIONS'].includes(upperMethod);

  if (isWrite) {
    await ensureCsrfCookie();
  }

  const headers = { Accept: 'application/json' };
  const xsrfToken = readCookie('XSRF-TOKEN');

  if (xsrfToken) {
    headers['X-XSRF-TOKEN'] = xsrfToken;
  }

  let payload;
  if (body !== undefined) {
    headers['Content-Type'] = 'application/json';
    payload = JSON.stringify(body);
  }

  let response;
  try {
    response = await fetch(`${API_BASE_URL}${API_PREFIX}${path}`, {
      method: upperMethod,
      credentials: 'include',
      headers,
      body: payload,
    });
  } catch {
    throw new ApiError('Unable to reach the server. Please try again.', 0);
  }

  // A stale CSRF cookie can happen after a session expires. Refresh it once.
  if (response.status === 419 && isWrite && retryOnCsrfFailure) {
    csrfRequest = null;
    return send(path, { method, body, retryOnCsrfFailure: false });
  }

  const text = await response.text();
  let json = null;

  if (text) {
    try {
      json = JSON.parse(text);
    } catch {
      json = null;
    }
  }

  if (!response.ok) {
    throw new ApiError(
      json?.message || `Request failed with status ${response.status}.`,
      response.status,
      json?.errors || {},
    );
  }

  return json?.data ?? null;
}

export const api = {
  get: (path) => send(path),
  post: (path, body) => send(path, { method: 'POST', body }),
  patch: (path, body) => send(path, { method: 'PATCH', body }),
};
