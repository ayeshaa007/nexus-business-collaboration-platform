import React, { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import toast from 'react-hot-toast';
import { authApi } from '../api/auth';
import { clearAuthToken, readAuthToken, saveAuthToken } from '../api/authToken';
import { SESSION_EXPIRED_EVENT } from '../api/client';
import { normalizeUser } from '../utils/apiModels';

const AuthContext = createContext(undefined);

export const AuthProvider = ({ children }) => {
  const [user, setUser] = useState(null);
  const [isLoading, setIsLoading] = useState(true);
  const userRef = useRef(null);

  useEffect(() => {
    userRef.current = user;
  }, [user]);

  // An authenticated API call returning 401 means the bearer token is invalid
  // or expired. Clear the stored token and stale user so protected routes
  // return to the sign-in page.
  useEffect(() => {
    const handleSessionExpired = () => {
      clearAuthToken();

      if (!userRef.current) return;

      userRef.current = null;
      setUser(null);
      toast.error('Your session has expired. Please sign in again.');
    };

    window.addEventListener(SESSION_EXPIRED_EVENT, handleSessionExpired);
    return () => window.removeEventListener(SESSION_EXPIRED_EVENT, handleSessionExpired);
  }, []);

  // Restore the user from the stored bearer token on first load. Without a
  // token there is no session to restore, so avoid an unnecessary 401 call.
  useEffect(() => {
    let isActive = true;

    if (!readAuthToken()) {
      setIsLoading(false);
      return () => {
        isActive = false;
      };
    }

    const restoreSession = async () => {
      try {
        const currentUser = await authApi.me();
        if (isActive) setUser(normalizeUser(currentUser));
      } catch (error) {
        // An invalid or expired token cannot be reused.
        clearAuthToken();

        // 401 simply means there is no active session.
        if (isActive && error.status !== 401 && error.status !== 0) {
          console.error('Unable to restore session:', error);
        }
      } finally {
        if (isActive) setIsLoading(false);
      }
    };

    restoreSession();

    return () => {
      isActive = false;
    };
  }, []);

  const login = useCallback(async (email, password, role) => {
    try {
      const payload = await authApi.login({ email, password, role });
      saveAuthToken(payload.token);
      const loggedInUser = normalizeUser(payload.user);
      setUser(loggedInUser);
      toast.success('Successfully logged in!');
      return loggedInUser;
    } catch (error) {
      toast.error(error.message);
      throw error;
    }
  }, []);

  const register = useCallback(async (name, email, password, role, passwordConfirmation) => {
    try {
      const payload = await authApi.register({
        name,
        email,
        password,
        password_confirmation: passwordConfirmation ?? '',
        role,
      });
      saveAuthToken(payload.token);
      const registeredUser = normalizeUser(payload.user);
      setUser(registeredUser);
      toast.success('Account created. Please verify your email address.');
      return registeredUser;
    } catch (error) {
      toast.error(error.message);
      throw error;
    }
  }, []);

  const resendVerificationEmail = useCallback(async () => {
    try {
      await authApi.resendVerificationEmail();
      toast.success('Verification email sent. Check your inbox.');
    } catch (error) {
      toast.error(error.message);
      throw error;
    }
  }, []);

  const verifyEmail = useCallback(async (signedUrl) => {
    try {
      await authApi.verifyEmail(signedUrl);
      const refreshedUser = await authApi.me();
      const normalized = normalizeUser(refreshedUser);
      setUser(normalized);
      toast.success('Email verified successfully.');
      return normalized;
    } catch (error) {
      toast.error(error.message);
      throw error;
    }
  }, []);

  const logout = useCallback(async () => {
    try {
      await authApi.logout();
      toast.success('Logged out successfully');
    } catch (error) {
      if (error.status !== 401) {
        toast.error(error.message);
      }
    } finally {
      // Local sign-out must always complete, even if the token was already
      // expired or the API request failed.
      clearAuthToken();
      setUser(null);
    }
  }, []);

  const forgotPassword = useCallback(async (email) => {
    try {
      await authApi.forgotPassword(email);
      toast.success('If an account exists, password reset instructions have been sent.');
    } catch (error) {
      toast.error(error.message);
      throw error;
    }
  }, []);

  const resetPassword = useCallback(async (token, newPassword, email, passwordConfirmation) => {
    try {
      await authApi.resetPassword({
        token,
        email,
        password: newPassword,
        password_confirmation: passwordConfirmation ?? '',
      });
      toast.success('Password reset successfully');
    } catch (error) {
      toast.error(error.message);
      throw error;
    }
  }, []);

  const updateProfile = useCallback(async (userId, updates) => {
    try {
      const updatedUser = await authApi.updateProfile(updates);
      setUser(normalizeUser(updatedUser));
      toast.success('Profile updated successfully');
      return updatedUser;
    } catch (error) {
      toast.error(error.message);
      throw error;
    }
  }, []);

  const value = {
    user,
    login,
    register,
    resendVerificationEmail,
    verifyEmail,
    logout,
    forgotPassword,
    resetPassword,
    updateProfile,
    isAuthenticated: !!user,
    isLoading,
  };

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
};

export const useAuth = () => {
  const context = useContext(AuthContext);

  if (context === undefined) {
    throw new Error('useAuth must be used within an AuthProvider');
  }

  return context;
};
