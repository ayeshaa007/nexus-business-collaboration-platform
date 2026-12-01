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

export const normalizeMessage = (message) => {
  if (!message) return null;

  return {
    ...message,
    sender: normalizeUser(message.sender),
    senderId: message.senderId ?? message.sender?.id ?? null,
    body: message.body ?? '',
    createdAt: message.createdAt ?? null,
    isRead: Boolean(message.isRead),
  };
};

export const normalizeConversation = (conversation) => {
  if (!conversation) return null;

  return {
    ...conversation,
    counterpart: normalizeUser(conversation.counterpart),
    participants: (conversation.participants ?? []).map(normalizeUser),
    lastMessage: normalizeMessage(conversation.lastMessage),
    unreadCount: conversation.unreadCount ?? 0,
  };
};
