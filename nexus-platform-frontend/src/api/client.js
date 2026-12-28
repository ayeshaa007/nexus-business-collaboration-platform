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

let csrfRequest = null;

function notifySessionExpired(path, status) {
  if (status !== 401 || typeof window === 'undefined' || PUBLIC_AUTH_PATHS.has(path)) {
    return;
  }

  window.dispatchEvent(new Event(SESSION_EXPIRED_EVENT));
}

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

async function request(path, { method = 'GET', body, retryOnCsrfFailure = true, headers: extraHeaders = {} } = {}) {
  const upperMethod = method.toUpperCase();
  const isWrite = !['GET', 'HEAD', 'OPTIONS'].includes(upperMethod);

  if (isWrite) {
    await ensureCsrfCookie();
  }

  const headers = { Accept: 'application/json', ...extraHeaders };
  const xsrfToken = readCookie('XSRF-TOKEN');

  if (xsrfToken) {
    headers['X-XSRF-TOKEN'] = xsrfToken;
  }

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
    response = await fetch(`${API_BASE_URL}${API_PREFIX}${path}`, {
      method: upperMethod,
      credentials: 'include',
      headers,
      body: payload,
      cache: 'no-store',
    });
  } catch {
    throw new ApiError('Unable to reach the server. Please try again.', 0);
  }

  // A stale CSRF cookie can happen after a session expires. Refresh it once.
  if (response.status === 419 && isWrite && retryOnCsrfFailure) {
    csrfRequest = null;
    return request(path, { method, body, retryOnCsrfFailure: false, headers: extraHeaders });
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
      credentials: 'include',
      headers: { Accept: 'application/json' },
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
        credentials: 'include',
        headers: { Accept: 'application/json, application/octet-stream' },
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
