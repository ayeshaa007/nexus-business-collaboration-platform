import { readAuthorizationHeader } from './authToken';
import { fetchWithNetworkRetry } from './networkRetry';

const API_BASE_URL = (import.meta.env.VITE_API_URL || '').trim().replace(/\/+$/, '');
const API_PREFIX = '/api/v1';

if (!API_BASE_URL) {
  // Fail loudly instead of silently talking to the developer's local API.
  // Local development gets VITE_API_URL from .env.development; production
  // builds get it from the deployment environment (and vite.config.js
  // refuses to build without it).
  throw new Error(
    'VITE_API_URL is not configured. Set VITE_API_URL to the API origin before starting or building the frontend.',
  );
}

export class ApiError extends Error {
  constructor(message, status = 0, errors = {}, retryAfter = null) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.errors = errors;
    this.retryAfter = retryAfter;
  }
}

export const SESSION_EXPIRED_EVENT = 'nexus:session-expired';

// Failed sign-in / recovery requests are form errors, not an expired session.
const PUBLIC_AUTH_PATHS = new Set([
  '/auth/login',
  '/auth/register',
  '/auth/forgot-password',
  '/auth/reset-password',
]);

function notifySessionExpired(path, status) {
  if (status !== 401 || typeof window === 'undefined' || PUBLIC_AUTH_PATHS.has(path)) {
    return;
  }

  window.dispatchEvent(new Event(SESSION_EXPIRED_EVENT));
}

async function request(path, { method = 'GET', body, headers: extraHeaders = {} } = {}) {
  const upperMethod = method.toUpperCase();
  const headers = {
    Accept: 'application/json',
    // The bearer token is read per request so login/logout updates apply
    // immediately without re-creating the API client.
    ...readAuthorizationHeader(),
    ...extraHeaders,
  };

  const isFormData = typeof FormData !== 'undefined' && body instanceof FormData;

  let payload;
  if (body !== undefined && isFormData) {
    // Let the browser set the multipart boundary; never set Content-Type manually.
    payload = body;
  } else if (body !== undefined) {
    headers['Content-Type'] = 'application/json';
    payload = JSON.stringify(body);
  }

  let response;
  try {
    response = await fetchWithNetworkRetry(
      `${API_BASE_URL}${API_PREFIX}${path}`,
      {
        method: upperMethod,
        credentials: 'omit',
        headers,
        body: payload,
        cache: 'no-store',
      },
      { path, method: upperMethod },
    );
  } catch {
    throw new ApiError('Unable to reach the server. Please try again.', 0);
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
    notifySessionExpired(path, response.status);

    throw new ApiError(
      json?.message || `Request failed with status ${response.status}.`,
      response.status,
      json?.errors || {},
      json?.meta?.retry_after ?? response.headers.get('Retry-After') ?? null,
    );
  }

  return json;
}

async function requestAbsolute(url) {
  let response;

  try {
    response = await fetch(url, {
      method: 'GET',
      credentials: 'omit',
      headers: { Accept: 'application/json', ...readAuthorizationHeader() },
      cache: 'no-store',
    });
  } catch {
    throw new ApiError('Unable to reach the server. Please try again.', 0);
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
      json?.meta?.retry_after ?? response.headers.get('Retry-After') ?? null,
    );
  }

  return json;
}

function parseFilename(disposition) {
  if (!disposition) return null;

  const utf8Match = disposition.match(/filename\*=UTF-8''([^;]+)/i);
  if (utf8Match) {
    try {
      return decodeURIComponent(utf8Match[1].trim().replace(/^"|"$/g, ''));
    } catch {
      return utf8Match[1].trim().replace(/^"|"$/g, '');
    }
  }

  const match = disposition.match(/filename="?([^";]+)"?/i);
  return match ? match[1].trim() : null;
}

export const api = {
  get: async (path, options = {}) => (await request(path, options))?.data ?? null,
  getAbsolute: async (url) => (await requestAbsolute(url))?.data ?? null,
  getPage: async (path, options = {}) => {
    const json = await request(path, options);
    return {
      data: json?.data ?? [],
      meta: json?.meta ?? {},
    };
  },
  post: async (path, body, options = {}) =>
    (await request(path, { ...options, method: 'POST', body }))?.data ?? null,
  patch: async (path, body, options = {}) =>
    (await request(path, { ...options, method: 'PATCH', body }))?.data ?? null,
  put: async (path, body, options = {}) =>
    (await request(path, { ...options, method: 'PUT', body }))?.data ?? null,
  delete: async (path, options = {}) =>
    (await request(path, { ...options, method: 'DELETE' }))?.data ?? null,
  upload: async (path, formData, options = {}) =>
    (await request(path, { ...options, method: 'POST', body: formData }))?.data ?? null,
  download: async (path) => {
    let response;
    try {
      response = await fetch(`${API_BASE_URL}${API_PREFIX}${path}`, {
        method: 'GET',
        credentials: 'omit',
        headers: {
          Accept: 'application/json, application/octet-stream',
          ...readAuthorizationHeader(),
        },
      });
    } catch {
      throw new ApiError('Unable to reach the server. Please try again.', 0);
    }

    if (!response.ok) {
      let json = null;
      try {
        json = await response.json();
      } catch {
        json = null;
      }

      notifySessionExpired(path, response.status);

      throw new ApiError(
        json?.message || `Download failed with status ${response.status}.`,
        response.status,
        json?.errors || {},
      );
    }

    return {
      blob: await response.blob(),
      filename: parseFilename(response.headers.get('content-disposition')),
    };
  },
};
