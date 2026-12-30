import React, { useCallback, useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import {
  AlertCircle,
  Ban,
  Calendar,
  Check,
  CheckCheck,
  CheckCircle2,
  ChevronLeft,
  ChevronRight,
  Clock,
  Loader2,
  MapPin,
  Pencil,
  Users,
  Video,
  X,
} from 'lucide-react';
import { Avatar } from '../ui/Avatar';
import { Badge } from '../ui/Badge';
import { Button } from '../ui/Button';
import { Textarea } from '../ui/Textarea';
import { meetingsApi } from '../../api/meetings';
import { normalizeMeeting, normalizeMeetingActivity } from '../../utils/apiModels';
import {
  formatViewerDate,
  formatViewerDateTime,
  formatViewerTime,
  formatViewerTimeRange,
  invitationStatusLabel,
  invitationStatusVariant,
  meetingActivityDescription,
  meetingErrorMessage,
  meetingFieldErrors,
  meetingStatusLabel,
  meetingStatusVariant,
  meetingTypeLabel,
} from '../../utils/meetings';

const emptyMeta = { currentPage: 1, lastPage: 1, total: 0 };

const detailRow = (label, value) => (
  <div className="rounded-lg bg-gray-50 p-3">
    <p className="text-[11px] uppercase tracking-wide text-gray-500">{label}</p>
    <p className="mt-1 text-sm font-medium text-gray-900">{value || '-'}</p>
  </div>
);

export const MeetingDetailsModal = ({
  isOpen,
  meetingId,
  onClose,
  onChanged,
  onEdit,
  currentUser,
}) => {
  const navigate = useNavigate();
  const [meeting, setMeeting] = useState(null);
  const [isLoading, setIsLoading] = useState(false);
  const [error, setError] = useState('');
  const [tab, setTab] = useState('details');
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');
  const [busyAction, setBusyAction] = useState('');
  const [cancelOpen, setCancelOpen] = useState(false);
  const [cancelReason, setCancelReason] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});
  const [confirmAction, setConfirmAction] = useState('');

  const [activities, setActivities] = useState([]);
  const [activityMeta, setActivityMeta] = useState(emptyMeta);
  const [activityPage, setActivityPage] = useState(1);
  const [isLoadingActivity, setIsLoadingActivity] = useState(false);
  const [activityError, setActivityError] = useState('');

  const loadMeeting = useCallback(async () => {
    if (!meetingId) return;

    setIsLoading(true);
    setError('');

    try {
      const response = await meetingsApi.show(meetingId);
      setMeeting(normalizeMeeting(response));
    } catch (loadError) {
      setError(meetingErrorMessage(loadError));
    } finally {
      setIsLoading(false);
    }
  }, [meetingId]);

  const loadActivity = useCallback(async () => {
    if (!meetingId) return;

    setIsLoadingActivity(true);
    setActivityError('');

    try {
      const response = await meetingsApi.activity(meetingId, {
        page: activityPage,
        per_page: 20,
      });

      setActivities(
        (response.data || []).map(normalizeMeetingActivity).filter(Boolean),
      );
      setActivityMeta(response.meta?.pagination || emptyMeta);
    } catch (loadError) {
      setActivityError(meetingErrorMessage(loadError));
    } finally {
      setIsLoadingActivity(false);
    }
  }, [meetingId, activityPage]);

  useEffect(() => {
    if (!isOpen) return;

    setTab('details');
    setSuccess('');
    setActionError('');
    setCancelOpen(false);
    setCancelReason('');
    setFieldErrors({});
    setConfirmAction('');
    setActivityPage(1);
    setActivities([]);
    loadMeeting();
  }, [isOpen, meetingId, loadMeeting]);

  useEffect(() => {
    if (!isOpen || tab !== 'activity') return;
    loadActivity();
  }, [isOpen, tab, loadActivity]);

  if (!isOpen) return null;

  const handleChanged = async () => {
    await loadMeeting();
    if (tab === 'activity') {
      await loadActivity();
    }
    onChanged?.();
  };

  const respond = async (status) => {
    if (!meeting) return;

    setBusyAction(`respond:${status}`);
    setActionError('');
    setFieldErrors({});
    setSuccess('');

    try {
      const response = await meetingsApi.respond(meeting.id, status);
      setMeeting(normalizeMeeting(response));
      setSuccess(`Invitation ${status}.`);
      await handleChanged();
    } catch (respondError) {
      setActionError(meetingErrorMessage(respondError));
    } finally {
      setBusyAction('');
    }
  };

  const cancelMeeting = async () => {
    if (!meeting) return;

    if (cancelReason.length > 1000) {
      setFieldErrors({ reason: 'The cancellation reason must not exceed 1000 characters.' });
      return;
    }

    setBusyAction('cancel');
    setActionError('');
    setFieldErrors({});
    setSuccess('');

    try {
      const response = await meetingsApi.cancel(meeting.id, cancelReason.trim());
      setMeeting(normalizeMeeting(response));
      setSuccess('Meeting cancelled.');
      setCancelOpen(false);
      setCancelReason('');
      await handleChanged();
    } catch (cancelError) {
      const nextFieldErrors = meetingFieldErrors(cancelError);
      if (nextFieldErrors.reason) {
        setFieldErrors(nextFieldErrors);
      } else {
        setActionError(meetingErrorMessage(cancelError));
      }
    } finally {
      setBusyAction('');
    }
  };

  const completeMeeting = async () => {
    if (!meeting) return;

    setBusyAction('complete');
    setActionError('');
    setFieldErrors({});
    setSuccess('');

    try {
      const response = await meetingsApi.complete(meeting.id);
      setMeeting(normalizeMeeting(response));
      setSuccess('Meeting marked as completed.');
      setConfirmAction('');
      await handleChanged();
    } catch (completeError) {
      setActionError(meetingErrorMessage(completeError));
    } finally {
      setBusyAction('');
    }
  };

  const removeParticipant = async (participant) => {
    if (!meeting || !participant?.user) return;

    setBusyAction(`remove:${participant.user.id}`);
    setActionError('');
    setFieldErrors({});
    setSuccess('');

    try {
      const response = await meetingsApi.removeParticipant(meeting.id, participant.user.id);
      setMeeting(normalizeMeeting(response));
      setSuccess(`${participant.user.name} was removed from the meeting.`);
      await handleChanged();
    } catch (removeError) {
      setActionError(meetingErrorMessage(removeError));
    } finally {
      setBusyAction('');
    }
  };

  const permissions = meeting?.permissions || {};
  const isOrganizer = Boolean(meeting?.isOrganizer);
  const viewerInvitation = meeting?.viewerInvitation;
  const tabs = [
    { id: 'details', label: 'Details' },
    { id: 'participants', label: `Participants${meeting ? ` (${meeting.participantCount})` : ''}` },
    { id: 'activity', label: 'Activity' },
  ];

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
      <div className="flex max-h-[92vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
        <div className="flex items-start justify-between border-b border-gray-200 px-5 py-4">
          <div className="min-w-0">
            <div className="flex flex-wrap items-center gap-2">
              <h3 className="truncate text-lg font-semibold text-gray-900">
                {meeting?.title || 'Meeting details'}
              </h3>
              {meeting && (
                <Badge variant={meetingStatusVariant(meeting.status)}>
                  {meeting.statusLabel || meetingStatusLabel(meeting.status)}
                </Badge>
              )}
            </div>
            {meeting && (
              <p className="mt-1 text-sm text-gray-500">
                {meetingTypeLabel(meeting.meetingType)} &middot;{' '}
                {formatViewerDateTime(meeting.startsAt)}
              </p>
            )}
          </div>
          <button
            type="button"
            onClick={onClose}
            className="rounded-full p-1 hover:bg-gray-100"
            aria-label="Close meeting details"
          >
            <X size={20} />
          </button>
        </div>

        {meeting && (
          <div className="flex gap-1 border-b border-gray-200 px-3">
            {tabs.map((item) => (
              <button
                key={item.id}
                type="button"
                onClick={() => setTab(item.id)}
                className={`border-b-2 px-3 py-2 text-sm font-medium transition ${
                  tab === item.id
                    ? 'border-primary-600 text-primary-700'
                    : 'border-transparent text-gray-500 hover:text-gray-700'
                }`}
              >
                {item.label}
              </button>
            ))}
          </div>
        )}

        <div className="flex-1 overflow-y-auto px-5 py-4">
          {isLoading ? (
            <div className="flex items-center justify-center gap-2 py-16 text-sm text-gray-500">
              <Loader2 size={18} className="animate-spin" />
              Loading meeting...
            </div>
          ) : error ? (
            <div className="py-12 text-center">
              <AlertCircle size={28} className="mx-auto mb-3 text-error-500" />
              <p className="text-sm text-gray-700">{error}</p>
              <Button variant="outline" className="mt-4" onClick={loadMeeting}>
                Try again
              </Button>
            </div>
          ) : !meeting ? (
            <p className="py-12 text-center text-sm text-gray-500">Meeting not available.</p>
          ) : (
            <>
              {(success || actionError) && (
                <div className="mb-4 space-y-2">
                  {success && (
                    <div className="flex items-start gap-2 rounded-lg border border-success-500/40 bg-success-50 p-3 text-sm text-success-700">
                      <CheckCircle2 size={16} className="mt-0.5 flex-shrink-0" />
                      <span>{success}</span>
                    </div>
                  )}
                  {actionError && (
                    <div className="flex items-start gap-2 rounded-lg border border-error-500/40 bg-error-50 p-3 text-sm text-error-700">
                      <AlertCircle size={16} className="mt-0.5 flex-shrink-0" />
                      <span>{actionError}</span>
                    </div>
                  )}
                </div>
              )}

              {tab === 'details' && (
                <div className="space-y-5">
                  <div className="rounded-lg border border-primary-100 bg-primary-50 p-3 text-sm text-primary-800">
                    <p className="flex items-center gap-2 font-medium">
                      <Clock size={15} />
                      {formatViewerDate(meeting.startsAt)}
                    </p>
                    <p className="mt-1">
                      {formatViewerTimeRange(meeting.startsAt, meeting.endsAt)} in your local time
                    </p>
                    <p className="mt-1 text-xs text-primary-700">
                      Event timezone: {meeting.timezone}. Stored and synchronized in UTC.
                    </p>
                  </div>

                  <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {detailRow('Starts', formatViewerTime(meeting.startsAt))}
                    {detailRow('Ends', formatViewerTime(meeting.endsAt))}
                    {detailRow('Type', meetingTypeLabel(meeting.meetingType))}
                    {detailRow(
                      'Your invitation',
                      viewerInvitation
                        ? invitationStatusLabel(viewerInvitation.status)
                        : isOrganizer
                          ? 'Organizer'
                          : '-',
                    )}
                  </div>

                  {meeting.location && (
                    <div className="flex items-start gap-2 rounded-lg border border-gray-200 p-3 text-sm text-gray-700">
                      {meeting.meetingType === 'virtual' ? (
                        <Video size={16} className="mt-0.5 text-primary-600" />
                      ) : (
                        <MapPin size={16} className="mt-0.5 text-primary-600" />
                      )}
                      <span className="break-words">{meeting.location}</span>
                    </div>
                  )}

                  <div>
                    <h4 className="text-sm font-semibold text-gray-900">Organizer</h4>
                    <div className="mt-2 flex items-center gap-2">
                      <Avatar
                        src={meeting.organizer?.avatarUrl}
                        alt={meeting.organizer?.name || 'Organizer'}
                        size="sm"
                      />
                      <div>
                        <p className="text-sm font-medium text-gray-900">
                          {meeting.organizer?.name || 'Organizer'}
                        </p>
                        <p className="text-xs capitalize text-gray-500">
                          {meeting.organizer?.role || 'entrepreneur'}
                        </p>
                      </div>
                    </div>
                  </div>

                  {meeting.description && (
                    <div>
                      <h4 className="text-sm font-semibold text-gray-900">Description</h4>
                      <p className="mt-1 whitespace-pre-line text-sm text-gray-600">
                        {meeting.description}
                      </p>
                    </div>
                  )}

                  {meeting.agenda && (
                    <div>
                      <h4 className="text-sm font-semibold text-gray-900">Agenda</h4>
                      <p className="mt-1 whitespace-pre-line text-sm text-gray-600">
                        {meeting.agenda}
                      </p>
                    </div>
                  )}

                  {meeting.deal && (
                    <div className="rounded-lg border border-gray-200 p-3">
                      <p className="text-[11px] uppercase tracking-wide text-gray-500">
                        Related deal
                      </p>
                      <div className="mt-1 flex flex-wrap items-center gap-2">
                        <span className="text-sm font-medium text-gray-900">
                          {meeting.deal.title}
                        </span>
                        <Badge variant="gray" size="sm">
                          {meeting.deal.statusLabel || meeting.deal.status}
                        </Badge>
                      </div>
                      <p className="mt-1 text-xs text-gray-500">
                        Linking a meeting to a deal does not grant access to deal documents.
                      </p>
                    </div>
                  )}

                  {meeting.status === 'cancelled' && (
                    <div className="rounded-lg border border-error-500/30 bg-error-50 p-3 text-sm text-error-700">
                      <p className="flex items-center gap-2 font-medium">
                        <Ban size={15} /> Meeting cancelled
                        {meeting.cancelledAt ? ` on ${formatViewerDate(meeting.cancelledAt)}` : ''}
                      </p>
                      {meeting.cancellationReason && (
                        <p className="mt-1">Reason: {meeting.cancellationReason}</p>
                      )}
                    </div>
                  )}

                  {meeting.status === 'completed' && (
                    <div className="rounded-lg border border-success-500/30 bg-success-50 p-3 text-sm text-success-700">
                      <p className="flex items-center gap-2 font-medium">
                        <CheckCheck size={15} /> Completed
                        {meeting.completedAt
                          ? ` on ${formatViewerDate(meeting.completedAt)}`
                          : ''}
                      </p>
                    </div>
                  )}
                </div>
              )}

              {tab === 'participants' && (
                <div className="space-y-2">
                  <div className="flex items-center gap-2 rounded-lg bg-gray-50 p-3">
                    <Avatar
                      src={meeting.organizer?.avatarUrl}
                      alt={meeting.organizer?.name || 'Organizer'}
                      size="sm"
                    />
                    <div className="flex-1">
                      <p className="text-sm font-medium text-gray-900">
                        {meeting.organizer?.name || 'Organizer'}
                      </p>
                      <p className="text-xs text-gray-500">Organizer</p>
                    </div>
                    <Badge variant="primary" size="sm">
                      Organizer
                    </Badge>
                  </div>

                  {meeting.participants.length === 0 ? (
                    <p className="py-8 text-center text-sm text-gray-500">
                      No participants have been invited.
                    </p>
                  ) : (
                    meeting.participants.map((participant) => (
                      <div
                        key={participant.user?.id || participant.user?.email}
                        className="flex items-center gap-2 rounded-lg border border-gray-200 p-3"
                      >
                        <Avatar
                          src={participant.user?.avatarUrl}
                          alt={participant.user?.name || 'Participant'}
                          size="sm"
                        />
                        <div className="min-w-0 flex-1">
                          <p className="truncate text-sm font-medium text-gray-900">
                            {participant.user?.name || 'Participant'}
                          </p>
                          <p className="text-xs capitalize text-gray-500">
                            {participant.user?.role || 'participant'}
                          </p>
                        </div>
                        <Badge
                          variant={invitationStatusVariant(participant.invitationStatus)}
                          size="sm"
                        >
                          {invitationStatusLabel(participant.invitationStatus)}
                        </Badge>
                        {permissions.removeParticipant &&
                          participant.user?.id !== currentUser?.id && (
                            <Button
                              variant="ghost"
                              size="xs"
                              isLoading={busyAction === `remove:${participant.user?.id}`}
                              onClick={() => removeParticipant(participant)}
                              title={`Remove ${participant.user?.name || 'participant'}`}
                            >
                              <X size={14} />
                            </Button>
                          )}
                      </div>
                    ))
                  )}
                </div>
              )}

              {tab === 'activity' && (
                <div>
                  {activityError && (
                    <div className="mb-3 flex items-start gap-2 rounded-lg border border-error-500/40 bg-error-50 p-3 text-sm text-error-700">
                      <AlertCircle size={16} className="mt-0.5 flex-shrink-0" />
                      <span>{activityError}</span>
                    </div>
                  )}

                  {isLoadingActivity ? (
                    <div className="flex items-center justify-center gap-2 py-12 text-sm text-gray-500">
                      <Loader2 size={18} className="animate-spin" />
                      Loading activity...
                    </div>
                  ) : activities.length === 0 ? (
                    <p className="py-12 text-center text-sm text-gray-500">
                      No activity has been recorded for this meeting yet.
                    </p>
                  ) : (
                    <ol className="relative ml-2 space-y-4 border-l border-gray-200">
                      {activities.map((activity) => (
                        <li key={activity.id} className="ml-4">
                          <span className="absolute -left-1.5 mt-1.5 h-3 w-3 rounded-full border-2 border-white bg-primary-500" />
                          <div className="flex flex-wrap items-center gap-2">
                            <p className="text-sm font-medium text-gray-900">
                              {activity.actor?.name || 'System'}
                            </p>
                            <Badge variant="gray" size="sm">
                              {activity.actionLabel || activity.action}
                            </Badge>
                          </div>
                          <p className="mt-0.5 text-sm text-gray-600">
                            {meetingActivityDescription(activity)}
                          </p>
                          <p className="mt-0.5 text-xs text-gray-500">
                            {formatViewerDateTime(activity.createdAt)}
                          </p>
                        </li>
                      ))}
                    </ol>
                  )}

                  {activityMeta.lastPage > 1 && (
                    <div className="mt-4 flex items-center justify-between border-t border-gray-200 pt-3">
                      <Button
                        variant="outline"
                        size="sm"
                        leftIcon={<ChevronLeft size={14} />}
                        disabled={isLoadingActivity || activityMeta.currentPage <= 1}
                        onClick={() => setActivityPage((value) => Math.max(1, value - 1))}
                      >
                        Previous
                      </Button>
                      <span className="text-xs text-gray-500">
                        Page {activityMeta.currentPage} of {activityMeta.lastPage}
                      </span>
                      <Button
                        variant="outline"
                        size="sm"
                        rightIcon={<ChevronRight size={14} />}
                        disabled={
                          isLoadingActivity || activityMeta.currentPage >= activityMeta.lastPage
                        }
                        onClick={() => setActivityPage((value) => value + 1)}
                      >
                        Next
                      </Button>
                    </div>
                  )}
                </div>
              )}
            </>
          )}
        </div>

        {meeting && !isLoading && !error && (
          <div className="border-t border-gray-200 px-5 py-3">
            {cancelOpen ? (
              <div className="space-y-2">
                <p className="text-sm font-medium text-gray-900">Cancel this meeting?</p>
                <Textarea
                  label="Cancellation reason (optional)"
                  value={cancelReason}
                  onChange={(event) => {
                    setCancelReason(event.target.value);
                    setFieldErrors((previous) => ({ ...previous, reason: undefined }));
                    setActionError('');
                  }}
                  rows={2}
                  maxLength={1000}
                  error={fieldErrors.reason}
                  helperText={`${cancelReason.length}/1000 characters`}
                  placeholder="Reason (optional)"
                  fullWidth
                />
                <div className="flex justify-end gap-2">
                  <Button
                    variant="outline"
                    size="sm"
                    onClick={() => {
                      setCancelOpen(false);
                      setCancelReason('');
                      setFieldErrors({});
                    }}
                    disabled={busyAction === 'cancel'}
                  >
                    Keep meeting
                  </Button>
                  <Button
                    variant="error"
                    size="sm"
                    isLoading={busyAction === 'cancel'}
                    onClick={cancelMeeting}
                  >
                    Confirm cancellation
                  </Button>
                </div>
              </div>
            ) : confirmAction === 'complete' ? (
              <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-sm text-gray-700">
                  Mark this meeting as completed? This cannot be undone.
                </p>
                <div className="flex gap-2">
                  <Button
                    variant="outline"
                    size="sm"
                    onClick={() => setConfirmAction('')}
                    disabled={busyAction === 'complete'}
                  >
                    Keep open
                  </Button>
                  <Button
                    variant="success"
                    size="sm"
                    isLoading={busyAction === 'complete'}
                    onClick={completeMeeting}
                  >
                    Confirm complete
                  </Button>
                </div>
              </div>
            ) : (
              <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex flex-wrap items-center gap-2">
                  {meeting.status === 'scheduled' &&
                    meeting.meetingType === 'virtual' &&
                    (isOrganizer || viewerInvitation?.status === 'accepted') && (
                      <Button
                        size="sm"
                        leftIcon={<Video size={14} />}
                        onClick={() => {
                          onClose?.();
                          navigate(`/video-call/${encodeURIComponent(meeting.id)}`);
                        }}
                      >
                        {meeting.room?.status === 'active' ? 'Join video room' : 'Video room'}
                      </Button>
                    )}

                  {meeting.status === 'scheduled' &&
                    viewerInvitation?.canRespond &&
                    permissions.respond && (
                      <>
                        <Button
                          variant="success"
                          size="sm"
                          leftIcon={<Check size={14} />}
                          isLoading={busyAction === 'respond:accepted'}
                          onClick={() => respond('accepted')}
                        >
                          Accept invitation
                        </Button>
                        <Button
                          variant="outline"
                          size="sm"
                          leftIcon={<X size={14} />}
                          isLoading={busyAction === 'respond:declined'}
                          onClick={() => respond('declined')}
                        >
                          Decline
                        </Button>
                      </>
                    )}

                  {isOrganizer && meeting.status === 'scheduled' && permissions.update && onEdit && (
                    <Button
                      variant="outline"
                      size="sm"
                      leftIcon={<Pencil size={14} />}
                      onClick={() => onEdit(meeting)}
                    >
                      Edit
                    </Button>
                  )}

                  {isOrganizer && meeting.status === 'scheduled' && permissions.complete && (
                    <Button
                      variant="secondary"
                      size="sm"
                      leftIcon={<CheckCheck size={14} />}
                      onClick={() => {
                        setConfirmAction('complete');
                        setFieldErrors({});
                        setActionError('');
                      }}
                    >
                      Mark completed
                    </Button>
                  )}

                  {isOrganizer && meeting.status === 'scheduled' && permissions.cancel && (
                    <Button
                      variant="error"
                      size="sm"
                      leftIcon={<Ban size={14} />}
                      onClick={() => {
                        setCancelOpen(true);
                        setFieldErrors({});
                        setActionError('');
                      }}
                    >
                      Cancel meeting
                    </Button>
                  )}
                </div>

                <div className="flex items-center gap-2 text-xs text-gray-500">
                  {meeting.status === 'scheduled' && (
                    <>
                      <Calendar size={13} />
                      {formatViewerTimeRange(meeting.startsAt, meeting.endsAt)}
                    </>
                  )}
                  {meeting.status !== 'scheduled' && (
                    <>
                      <Users size={13} />
                      {meetingStatusLabel(meeting.status)} meeting
                    </>
                  )}
                </div>
              </div>
            )}
          </div>
        )}
      </div>
    </div>
  );
};
