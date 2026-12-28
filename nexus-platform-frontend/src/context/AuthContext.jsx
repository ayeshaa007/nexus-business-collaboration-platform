import React, { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import toast from 'react-hot-toast';
import { authApi } from '../api/auth';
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

  // An authenticated API call returning 401 means the cookie session expired.
  // Clear the stale user so protected routes return to the sign-in page.
  useEffect(() => {
    const handleSessionExpired = () => {
      if (!userRef.current) return;

      userRef.current = null;
      setUser(null);
      toast.error('Your session has expired. Please sign in again.');
    };

    window.addEventListener(SESSION_EXPIRED_EVENT, handleSessionExpired);
    return () => window.removeEventListener(SESSION_EXPIRED_EVENT, handleSessionExpired);
  }, []);

  // Restore the Sanctum session from the HttpOnly cookie on first load.
  useEffect(() => {
    let isActive = true;

    const restoreSession = async () => {
      try {
        const currentUser = await authApi.me();
        if (isActive) setUser(normalizeUser(currentUser));
      } catch (error) {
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
      const loggedInUser = await authApi.login({ email, password, role });
      setUser(normalizeUser(loggedInUser));
      toast.success('Successfully logged in!');
      return loggedInUser;
    } catch (error) {
      toast.error(error.message);
      throw error;
    }
  }, []);

  const register = useCallback(async (name, email, password, role) => {
    try {
      const registeredUser = await authApi.register({
        name,
        email,
        password,
        password_confirmation: password,
        role,
      });
      setUser(normalizeUser(registeredUser));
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

  const resetPassword = useCallback(async (token, newPassword, email) => {
    try {
      await authApi.resetPassword({
        token,
        email,
        password: newPassword,
        password_confirmation: newPassword,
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
