import { format } from 'date-fns';
import { normalizeFieldErrors } from './validation.js';

export const meetingStatusByValue = {
  scheduled: { label: 'Scheduled', variant: 'primary' },
  completed: { label: 'Completed', variant: 'secondary' },
  cancelled: { label: 'Cancelled', variant: 'gray' },
};

export const meetingStatusLabel = (value) =>
  meetingStatusByValue[value]?.label || value || 'Unknown';

export const meetingStatusVariant = (value) =>
  meetingStatusByValue[value]?.variant || 'gray';

export const invitationStatusByValue = {
  pending: { label: 'Pending', variant: 'warning' },
  accepted: { label: 'Accepted', variant: 'success' },
  declined: { label: 'Declined', variant: 'error' },
};

export const invitationStatusLabel = (value) =>
  invitationStatusByValue[value]?.label || value || 'Pending';

export const invitationStatusVariant = (value) =>
  invitationStatusByValue[value]?.variant || 'gray';

export const meetingTypeOptions = [
  { value: 'virtual', label: 'Virtual' },
  { value: 'in_person', label: 'In person' },
  { value: 'phone', label: 'Phone' },
  { value: 'other', label: 'Other' },
];

export const meetingTypeLabel = (value) =>
  meetingTypeOptions.find((option) => option.value === value)?.label || value || 'Meeting';

const fallbackTimezones = [
  'UTC',
  'America/Los_Angeles',
  'America/Denver',
  'America/Chicago',
  'America/New_York',
  'America/Sao_Paulo',
  'Europe/London',
  'Europe/Paris',
  'Europe/Berlin',
  'Europe/Madrid',
  'Europe/Rome',
  'Europe/Amsterdam',
  'Europe/Stockholm',
  'Africa/Cairo',
  'Africa/Johannesburg',
  'Asia/Dubai',
  'Asia/Karachi',
  'Asia/Kolkata',
  'Asia/Singapore',
  'Asia/Hong_Kong',
  'Asia/Shanghai',
  'Asia/Tokyo',
  'Asia/Seoul',
  'Australia/Sydney',
  'Australia/Perth',
  'Pacific/Auckland',
];

export const browserTimeZone = () => {
  try {
    return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
  } catch {
    return 'UTC';
  }
};

export const timezoneOptions = () => {
  let zones = fallbackTimezones;

  try {
    if (typeof Intl.supportedValuesOf === 'function') {
      zones = Intl.supportedValuesOf('timeZone');
    }
  } catch {
    zones = fallbackTimezones;
  }

  const merged = new Set(['UTC', browserTimeZone(), ...zones]);

  return Array.from(merged).sort((a, b) => a.localeCompare(b));
};

export const isValidTimeZone = (timeZone) => {
  if (!timeZone) return false;

  try {
    new Intl.DateTimeFormat('en-US', { timeZone }).format(new Date());
    return true;
  } catch {
    return false;
  }
};

const asDate = (value) => {
  if (!value) return null;

  const date = value instanceof Date ? value : new Date(value);

  return Number.isNaN(date.getTime()) ? null : date;
};

export const meetingDateKey = (value) => {
  const date = asDate(value);

  return date ? format(date, 'yyyy-MM-dd') : '';
};

export const formatViewerDate = (value) => {
  const date = asDate(value);

  return date ? format(date, 'EEE, MMM d, yyyy') : '-';
};

export const formatViewerShortDate = (value) => {
  const date = asDate(value);

  return date ? format(date, 'MMM d, yyyy') : '-';
};

export const formatViewerTime = (value) => {
  const date = asDate(value);

  return date ? format(date, 'h:mm a') : '-';
};

export const formatViewerDateTime = (value) => {
  const date = asDate(value);

  return date ? format(date, 'MMM d, yyyy, h:mm a') : '-';
};

export const formatViewerTimeRange = (startsAt, endsAt) =>
  `${formatViewerTime(startsAt)} – ${formatViewerTime(endsAt)}`;

export const formatViewerDateTimeRange = (startsAt, endsAt) =>
  `${formatViewerDateTime(startsAt)} – ${formatViewerTime(endsAt)}`;

export const toTimeZoneWallClock = (value, timeZone) => {
  const date = asDate(value);

  if (!date) return '';

  const zone = isValidTimeZone(timeZone) ? timeZone : undefined;

  try {
    const parts = new Intl.DateTimeFormat('en-CA', {
      timeZone: zone,
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
      hour: '2-digit',
      minute: '2-digit',
      hour12: false,
    }).formatToParts(date);

    const part = (type) => parts.find((item) => item.type === type)?.value || '00';
    const hour = part('hour') === '24' ? '00' : part('hour');

    return `${part('year')}-${part('month')}-${part('day')}T${hour}:${part('minute')}`;
  } catch {
    return format(date, "yyyy-MM-dd'T'HH:mm");
  }
};

export const toLocalWallClock = (value) => {
  const date = asDate(value);

  return date ? format(date, "yyyy-MM-dd'T'HH:mm") : '';
};

export const wallClockToDate = (value) => {
  if (!value) return null;

  const date = new Date(value);

  return Number.isNaN(date.getTime()) ? null : date;
};

export const meetingVisualState = (meeting) => {
  if (!meeting) {
    return { key: 'scheduled', label: 'Scheduled', variant: 'primary', chip: '', dot: '' };
  }

  if (meeting.status === 'cancelled') {
    return {
      key: 'cancelled',
      label: 'Cancelled',
      variant: 'gray',
      chip: 'border-gray-200 bg-gray-100 text-gray-500 line-through',
      dot: 'bg-gray-400',
    };
  }

  if (meeting.status === 'completed') {
    return {
      key: 'completed',
      label: 'Completed',
      variant: 'secondary',
      chip: 'border-secondary-200 bg-secondary-50 text-secondary-700',
      dot: 'bg-secondary-500',
    };
  }

  const invitation = meeting.viewerInvitation?.status;

  if (invitation === 'pending') {
    return {
      key: 'pending',
      label: 'Pending',
      variant: 'warning',
      chip: 'border-warning-200 bg-warning-50 text-warning-700',
      dot: 'bg-warning-500',
    };
  }

  if (invitation === 'declined') {
    return {
      key: 'declined',
      label: 'Declined',
      variant: 'error',
      chip: 'border-error-200 bg-error-50 text-error-700',
      dot: 'bg-error-500',
    };
  }

  if (invitation === 'accepted') {
    return {
      key: 'accepted',
      label: 'Accepted',
      variant: 'success',
      chip: 'border-success-200 bg-success-50 text-success-700',
      dot: 'bg-success-500',
    };
  }

  return {
    key: 'scheduled',
    label: 'Scheduled',
    variant: 'primary',
    chip: 'border-primary-200 bg-primary-50 text-primary-700',
    dot: 'bg-primary-500',
  };
};

export const isMeetingUpcoming = (meeting) => {
  if (!meeting || meeting.status !== 'scheduled') return false;

  const startsAt = asDate(meeting.startsAt);

  return startsAt ? startsAt.getTime() >= Date.now() : false;
};

export const meetingCounterpart = (meeting, viewerId) => {
  if (!meeting) return null;

  if (meeting.isOrganizer || meeting.organizer?.id === viewerId) {
    return meeting.participants?.find((participant) => participant.user)?.user || null;
  }

  return meeting.organizer || null;
};

export const meetingErrorMessage = (error) => {
  if (!error) return 'Something went wrong. Please try again.';

  if (error.status === 0) {
    return 'Unable to reach the server. Please check your connection and try again.';
  }

  if (error.status === 401 || error.status === 419) {
    return 'Your session has expired. Please sign in again.';
  }

  if (error.status === 403) {
    return 'You are not authorized to perform this action.';
  }

  if (error.status === 404) {
    return 'This meeting is no longer available.';
  }

  return error.message || 'Unable to complete the request. Please try again.';
};

export const meetingFieldErrors = (error) => normalizeFieldErrors(error);

export const validateMeetingForm = (
  {
    title = '',
    description = '',
    agenda = '',
    startsAt = '',
    endsAt = '',
    timezone = '',
    meetingType = '',
    location = '',
    participantIds = [],
  } = {},
  { isEditing = false } = {},
) => {
  const errors = {};

  if (!String(title).trim()) {
    errors.title = 'A meeting title is required.';
  } else if (String(title).trim().length > 150) {
    errors.title = 'The meeting title must not exceed 150 characters.';
  }

  if (!startsAt) {
    errors.startsAt = 'Start time is required.';
  }

  if (!endsAt) {
    errors.endsAt = 'End time is required.';
  }

  if (startsAt && endsAt) {
    const start = new Date(startsAt);
    const end = new Date(endsAt);
    if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime())) {
      errors.endsAt = 'Enter valid start and end times.';
    } else if (end <= start) {
      errors.endsAt = 'The end time must be after the start time.';
    }
  }

  if (!String(timezone).trim()) {
    errors.timezone = 'Select a timezone.';
  }

  if (!['virtual', 'in_person', 'phone', 'other'].includes(meetingType)) {
    errors.meetingType = 'Select a meeting type.';
  }

  if (meetingType === 'in_person' && !String(location).trim()) {
    errors.location = 'A location is required for in-person meetings.';
  } else if (String(location).length > 255) {
    errors.location = 'The location must not exceed 255 characters.';
  }

  if (!isEditing && (!Array.isArray(participantIds) || participantIds.length === 0)) {
    errors.participantIds = 'Select at least one participant.';
  }

  if (String(description ?? '').length > 5000) {
    errors.description = 'The description must not exceed 5000 characters.';
  }

  if (String(agenda ?? '').length > 5000) {
    errors.agenda = 'The agenda must not exceed 5000 characters.';
  }

  return errors;
};

const activityFieldLabels = {
  title: 'title',
  description: 'description',
  agenda: 'agenda',
  startsAt: 'start time',
  endsAt: 'end time',
  timezone: 'timezone',
  meetingType: 'meeting type',
  location: 'location',
  dealId: 'deal',
};

export const meetingActivityDescription = (activity) => {
  if (!activity) return '';

  const action = activity.action;
  const metadata = activity.metadata || {};
  const newValues = activity.newValues || {};

  if (action === 'created') {
    return 'Meeting created';
  }

  if (action === 'participant_invited') {
    return metadata.name ? `Invited ${metadata.name}` : 'Participant invited';
  }

  if (action === 'participant_removed') {
    return metadata.name ? `Removed ${metadata.name}` : 'Participant removed';
  }

  if (action === 'invitation_accepted') {
    return metadata.name ? `${metadata.name} accepted the invitation` : 'Invitation accepted';
  }

  if (action === 'invitation_declined') {
    return metadata.name ? `${metadata.name} declined the invitation` : 'Invitation declined';
  }

  if (action === 'rescheduled') {
    return newValues.startsAt
      ? `Rescheduled to ${formatViewerDateTime(newValues.startsAt)}`
      : 'Meeting rescheduled';
  }

  if (action === 'cancelled') {
    return metadata.reason ? `Cancelled: ${metadata.reason}` : 'Meeting cancelled';
  }

  if (action === 'room_started') {
    return 'Video meeting room started';
  }

  if (action === 'room_joined') {
    return metadata.name ? `${metadata.name} joined the video room` : 'Participant joined the video room';
  }

  if (action === 'room_left') {
    return metadata.name ? `${metadata.name} left the video room` : 'Participant left the video room';
  }

  if (action === 'room_ended') {
    return 'Video meeting room ended';
  }

  if (action === 'completed') {
    return 'Meeting marked as completed';
  }

  const changed = (metadata.changedFields || Object.keys(newValues))
    .map((field) => activityFieldLabels[field] || field)
    .filter(Boolean);

  if (changed.length > 0) {
    return `Updated ${changed.join(', ')}`;
  }

  return activity.actionLabel || action || 'Meeting activity';
};
