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

export const normalizeDocument = (document) => {
  if (!document) return null;

  return {
    ...document,
    name: document.name || 'Untitled document',
    category: document.category || 'other',
    categoryLabel: document.categoryLabel || 'Other',
    size: Number(document.size ?? 0),
    owner: normalizeUser(document.owner),
    isOwner: Boolean(document.isOwner),
    sharedWithMe: Boolean(document.sharedWithMe),
    permission: document.permission || (document.isOwner ? 'owner' : 'view'),
    activeShareCount: Number(document.activeShareCount ?? 0),
  };
};

export const normalizeDocumentShare = (share) => {
  if (!share) return null;

  return {
    ...share,
    recipient: normalizeUser(share.recipient),
    sharedBy: normalizeUser(share.sharedBy),
    isActive: Boolean(share.isActive),
    isExpired: Boolean(share.isExpired),
  };
};

export const normalizeDocumentActivity = (activity) => {
  if (!activity) return null;

  return {
    ...activity,
    actor: normalizeUser(activity.actor),
    metadata: activity.metadata ?? {},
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

export const normalizeDeal = (deal) => {
  if (!deal) return null;

  return {
    ...deal,
    proposedAmount: deal.proposedAmount ?? '0.00',
    proposedAmountMinor: Number(deal.proposedAmountMinor ?? 0),
    currency: deal.currency || 'USD',
    financialTermsLocked:
      Boolean(deal.financialTermsLocked) || deal.status === 'accepted',
    entrepreneur: normalizeUser(deal.entrepreneur),
    investor: normalizeUser(deal.investor),
    counterpart: normalizeUser(deal.counterpart),
    initiatedBy: normalizeUser(deal.initiatedBy),
    permissions: deal.permissions ?? {},
    allowedTransitions: deal.allowedTransitions ?? [],
  };
};

export const normalizeDealActivity = (activity) => {
  if (!activity) return null;

  return {
    ...activity,
    actor: normalizeUser(activity.actor),
    oldValues: activity.oldValues ?? {},
    newValues: activity.newValues ?? {},
    metadata: activity.metadata ?? {},
  };
};

export const normalizeMeetingParticipant = (participant) => {
  if (!participant) return null;

  return {
    ...participant,
    user: normalizeUser(participant.user),
    invitationStatus: participant.invitationStatus || 'pending',
    invitationStatusLabel: participant.invitationStatusLabel || 'Pending',
  };
};

export const normalizeMeeting = (meeting) => {
  if (!meeting) return null;

  return {
    ...meeting,
    organizer: normalizeUser(meeting.organizer),
    participants: (meeting.participants || [])
      .map(normalizeMeetingParticipant)
      .filter(Boolean),
    deal: meeting.deal ?? null,
    viewerInvitation: meeting.viewerInvitation ?? null,
    permissions: meeting.permissions ?? {},
    allowedStatusTransitions: meeting.allowedStatusTransitions ?? [],
    participantCount: Number(meeting.participantCount ?? 0),
  };
};

export const normalizeMeetingActivity = (activity) => {
  if (!activity) return null;

  return {
    ...activity,
    actor: normalizeUser(activity.actor),
    oldValues: activity.oldValues ?? {},
    newValues: activity.newValues ?? {},
    metadata: activity.metadata ?? {},
  };
};

export const normalizeMeetingRoomParticipant = (participant) => {
  if (!participant) return null;

  return {
    ...participant,
    user: normalizeUser(participant.user),
    sessionId: participant.sessionId || null,
    joinedAt: participant.joinedAt || null,
    lastSeenAt: participant.lastSeenAt || null,
    leftAt: participant.leftAt || null,
  };
};

export const normalizeMeetingRoom = (room) => {
  if (!room) return null;

  return {
    ...room,
    participants: (room.participants || [])
      .map(normalizeMeetingRoomParticipant)
      .filter(Boolean),
  };
};

export const normalizeMeetingRoomInfo = (info) => {
  if (!info) return null;

  return {
    ...info,
    room: normalizeMeetingRoom(info.room),
    access: info.access ?? {},
  };
};

export const normalizeMeetingSignal = (signal) => {
  if (!signal) return null;

  return {
    ...signal,
    payload: signal.payload ?? {},
  };
};

export const normalizeWallet = (wallet) => {
  if (!wallet) return null;

  return {
    ...wallet,
    balanceValue: Number(wallet.balance ?? 0),
    reservedValue: Number(wallet.reserved ?? 0),
    totalValue: Number(wallet.total ?? 0),
    availableCurrencies: wallet.availableCurrencies?.length
      ? wallet.availableCurrencies
      : [wallet.currency || 'USD'],
    permissions: wallet.permissions ?? {},
  };
};

export const normalizeWalletTransaction = (transaction) => {
  if (!transaction) return null;

  return {
    ...transaction,
    amountValue: Number(transaction.amount ?? 0),
    balanceAfterValue: Number(transaction.balanceAfter ?? 0),
    reservedAfterValue: Number(transaction.reservedAfter ?? 0),
    isCredit: ['deposit', 'escrow_release', 'escrow_refund'].includes(transaction.type),
    isSimulated: transaction.isSimulated ?? true,
  };
};

export const normalizeEscrow = (escrow) => {
  if (!escrow) return null;

  return {
    ...escrow,
    amountValue: Number(escrow.amount ?? 0),
    isPartial: Boolean(escrow.isPartial),
    initiatedBy: normalizeUser(escrow.initiatedBy),
    funder: normalizeUser(escrow.funder),
    beneficiary: normalizeUser(escrow.beneficiary),
    counterpart: normalizeUser(escrow.counterpart),
    permissions: escrow.permissions ?? {},
    allowedActions: escrow.allowedActions ?? [],
    activityCount: Number(escrow.activityCount ?? 0),
  };
};

export const normalizeEscrowActivity = (activity) => {
  if (!activity) return null;

  return {
    ...activity,
    actor: normalizeUser(activity.actor),
    oldValues: activity.oldValues ?? {},
    newValues: activity.newValues ?? {},
    metadata: activity.metadata ?? {},
  };
};



