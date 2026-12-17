export const meetingRoomErrorMessage = (error) => {
  if (!error) return 'Something went wrong. Please try again.';

  if (error.status === 401) {
    return 'Your meeting room access has expired. Rejoin the meeting to continue.';
  }

  if (error.status === 403) {
    return error.message || 'You are not authorized to access this meeting room.';
  }

  if (error.status === 404) {
    return 'This meeting room is no longer available.';
  }

  if (error.status === 409) {
    return error.message || 'This meeting room has ended.';
  }

  if (error.status === 422) {
    return error.message || 'This meeting cannot be joined right now.';
  }

  return error.message || 'Unable to connect to the meeting room. Please try again.';
};

export const mediaErrorMessage = (error) => {
  const name = error?.name || '';

  if (name === 'NotAllowedError' || name === 'SecurityError') {
    return 'Camera or microphone permission was denied. You can join with media off and enable devices from your browser settings.';
  }

  if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
    return 'No camera or microphone was found. You can still join and listen to other participants.';
  }

  if (name === 'NotReadableError' || name === 'TrackStartError') {
    return 'Your camera or microphone is already in use by another application.';
  }

  if (name === 'OverconstrainedError') {
    return 'The requested camera or microphone settings are not supported by this device.';
  }

  if (name === 'TimeoutError') {
    return 'Camera and microphone did not respond. Check your browser permissions, or join without media.';
  }

  return 'Unable to access camera or microphone. You can still join with media off.';
};

export const formatCallDuration = (seconds) => {
  const safe = Math.max(0, Number(seconds) || 0);
  const hours = Math.floor(safe / 3600);
  const minutes = Math.floor((safe % 3600) / 60);
  const secs = safe % 60;

  if (hours > 0) {
    return `${hours}:${minutes.toString().padStart(2, '0')}:${secs
      .toString()
      .padStart(2, '0')}`;
  }

  return `${minutes}:${secs.toString().padStart(2, '0')}`;
};

export const isRoomWindowOpen = (info) => {
  if (!info?.joinOpensAt || !info?.joinClosesAt) return false;

  const now = Date.now();
  const opens = new Date(info.joinOpensAt).getTime();
  const closes = new Date(info.joinClosesAt).getTime();

  return now >= opens && now <= closes;
};

export const participantInitials = (name) => {
  if (!name) return '?';

  return name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase())
    .join('');
};

export const connectionLabel = (state) => {
  if (state === 'connected') return 'Connected';
  if (state === 'connecting') return 'Connecting';
  if (state === 'reconnecting') return 'Reconnecting';
  if (state === 'failed') return 'Connection lost';
  if (state === 'disconnected') return 'Disconnected';

  return 'Waiting';
};

export const participantStatusLabel = (participant) => {
  if (!participant) return 'Connecting';

  if (participant.leftAt) return 'Left';

  return participant.connectionState === 'connected'
    ? 'Connected'
    : connectionLabel(participant.connectionState);
};

export const shouldInitiateConnection = (myUserId, peer) => {
  const mine = String(myUserId || '');
  const theirs = String(peer?.user?.id || '');

  if (!mine || !theirs) return false;

  // A stable rule that both sides can compute identically. Join order changes
  // on reconnects, so it cannot be used to decide who sends the offer.
  return mine < theirs;
};
