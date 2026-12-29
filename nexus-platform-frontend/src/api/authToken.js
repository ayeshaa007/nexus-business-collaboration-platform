// Bearer token lives in sessionStorage (not localStorage) so it is cleared
// when the tab closes and is never shared with legacy app data.
export const AUTH_TOKEN_STORAGE_KEY = 'nexus.auth.token';

const storageAvailable = () => typeof sessionStorage !== 'undefined';

export const readAuthToken = () => {
  if (!storageAvailable()) return null;

  try {
    return sessionStorage.getItem(AUTH_TOKEN_STORAGE_KEY) || null;
  } catch {
    return null;
  }
};

export const saveAuthToken = (token) => {
  if (!storageAvailable()) return;

  try {
    if (token) sessionStorage.setItem(AUTH_TOKEN_STORAGE_KEY, token);
    else sessionStorage.removeItem(AUTH_TOKEN_STORAGE_KEY);
  } catch {
    /* storage unavailable - the session just won't persist across reloads */
  }
};

export const clearAuthToken = () => {
  if (!storageAvailable()) return;

  try {
    sessionStorage.removeItem(AUTH_TOKEN_STORAGE_KEY);
  } catch {
    /* storage unavailable */
  }
};

export const readAuthorizationHeader = () => {
  const token = readAuthToken();

  return token ? { Authorization: `Bearer ${token}` } : {};
};
