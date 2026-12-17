export const dashboardPathForRole = (role) => {
  if (role === 'investor') return '/dashboard/investor';
  if (role === 'admin') return '/investors';
  return '/dashboard/entrepreneur';
};
