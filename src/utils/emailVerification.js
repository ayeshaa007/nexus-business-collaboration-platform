export const isEmailVerified = (user) => Boolean(user?.emailVerified);

export const isEmailVerificationPending = (user) =>
  Boolean(user) && user.emailVerified === false;

export const emailVerificationErrorMessage = (error) => {
  if (!error) {
    return 'Unable to verify your email address. Please request a new link.';
  }

  if (error.status === 401) {
    return 'Please sign in, then open the verification link again.';
  }

  if (error.status === 403) {
    return 'This verification link is invalid or has expired. Request a new email from your dashboard.';
  }

  if (error.status === 0) {
    return 'Unable to reach the server. Please try again.';
  }

  return error.message || 'Unable to verify your email address.';
};
