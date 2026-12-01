export const normalizeUser = (user) => {
  if (!user) return null;

  const profile = user.profile ?? {};

  return {
    ...user,
    ...profile,
    profile,
    avatarUrl: user.avatarUrl ?? null,
    bio: user.bio ?? '',
    investmentInterests: profile.investmentInterests ?? [],
    investmentStage: profile.investmentStage ?? [],
    portfolioCompanies: profile.portfolioCompanies ?? [],
    totalInvestments: profile.totalInvestments ?? 0,
    isOnline: user.isOnline ?? false,
  };
};

export const normalizeCollaborationRequest = (request, currentUserId) => {
  if (!request) return null;

  const sender = normalizeUser(request.sender);
  const recipient = normalizeUser(request.recipient);
  const isOutgoing = sender?.id === currentUserId;
  const counterpart = isOutgoing ? recipient : sender;

  return {
    ...request,
    sender,
    recipient,
    counterpart,
    isOutgoing,
    isIncoming: !isOutgoing,
    investorId: sender?.role === 'investor' ? sender.id : recipient?.id,
    entrepreneurId: sender?.role === 'entrepreneur' ? sender.id : recipient?.id,
  };
};

export const normalizeNotification = (notification) => {
  if (!notification) return null;

  return {
    ...notification,
    isRead: notification.isRead ?? Boolean(notification.readAt),
    actor: notification.actor ?? null,
  };
};
