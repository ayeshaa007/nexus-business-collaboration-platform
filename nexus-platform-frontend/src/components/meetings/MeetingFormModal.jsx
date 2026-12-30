import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Loader2, X } from 'lucide-react';
import { Button } from '../ui/Button';
import { Input } from '../ui/Input';
import { Select } from '../ui/Select';
import { Textarea } from '../ui/Textarea';
import { FormAlert } from '../ui/FormAlert';
import { FieldError } from '../ui/FieldError';
import { usersApi } from '../../api/users';
import { dealsApi } from '../../api/deals';
import { meetingsApi } from '../../api/meetings';
import { normalizeDeal, normalizeMeeting, normalizeUser } from '../../utils/apiModels';
import {
  browserTimeZone,
  formatViewerShortDate,
  meetingErrorMessage,
  meetingFieldErrors,
  meetingTypeOptions,
  toLocalWallClock,
  timezoneOptions,
  toTimeZoneWallClock,
  validateMeetingForm,
  wallClockToDate,
} from '../../utils/meetings';
import { dealStatusLabel } from '../../utils/deals';

const buildInitialForm = (meeting, initialDate) => {
  if (meeting) {
    return {
      title: meeting.title || '',
      description: meeting.description || '',
      agenda: meeting.agenda || '',
      startsAt: toTimeZoneWallClock(meeting.startsAt, meeting.timezone),
      endsAt: toTimeZoneWallClock(meeting.endsAt, meeting.timezone),
      timezone: meeting.timezone || browserTimeZone(),
      meetingType: meeting.meetingType || 'virtual',
      location: meeting.location || '',
      dealId: meeting.deal?.id || '',
      participantIds: (meeting.participants || [])
        .map((participant) => participant.user?.id)
        .filter(Boolean),
    };
  }

  const base = initialDate ? wallClockToDate(`${initialDate}T09:00`) : null;
  const start = base || new Date(Date.now() + 60 * 60 * 1000);
  const end = new Date(start.getTime() + 60 * 60 * 1000);

  return {
    title: '',
    description: '',
    agenda: '',
    startsAt: toLocalWallClock(start),
    endsAt: toLocalWallClock(end),
    timezone: browserTimeZone(),
    meetingType: 'virtual',
    location: '',
    dealId: '',
    participantIds: [],
  };
};

export const MeetingFormModal = ({
  isOpen,
  meeting = null,
  initialDate = null,
  onClose,
  onSaved,
}) => {
  const isEditing = Boolean(meeting);
  const [form, setForm] = useState(() => buildInitialForm(meeting, initialDate));
  const [participants, setParticipants] = useState([]);
  const [deals, setDeals] = useState([]);
  const [isLoadingOptions, setIsLoadingOptions] = useState(false);
  const [optionsError, setOptionsError] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});
  const [submitError, setSubmitError] = useState('');
  const [isSaving, setIsSaving] = useState(false);

  const titleRef = useRef(null);
  const startsAtRef = useRef(null);
  const endsAtRef = useRef(null);
  const timezoneRef = useRef(null);
  const meetingTypeRef = useRef(null);
  const locationRef = useRef(null);
  const participantsRef = useRef(null);
  const descriptionRef = useRef(null);
  const agendaRef = useRef(null);

  const timezones = useMemo(() => timezoneOptions(), []);

  useEffect(() => {
    if (!isOpen) return undefined;

    setForm(buildInitialForm(meeting, initialDate));
    setFieldErrors({});
    setSubmitError('');
    setOptionsError('');
    setIsLoadingOptions(true);

    let isActive = true;

    Promise.all([
      usersApi.discover({ per_page: 50 }).catch(() => ({ data: [] })),
      dealsApi.list({ per_page: 50 }).catch(() => ({ data: [] })),
    ])
      .then(([userResult, dealResult]) => {
        if (!isActive) return;

        setParticipants((userResult.data || []).map(normalizeUser).filter(Boolean));
        setDeals((dealResult.data || []).map(normalizeDeal).filter(Boolean));
      })
      .catch((error) => {
        if (isActive) setOptionsError(meetingErrorMessage(error));
      })
      .finally(() => {
        if (isActive) setIsLoadingOptions(false);
      });

    return () => {
      isActive = false;
    };
  }, [isOpen, meeting, initialDate]);

  const participantOptions = useMemo(() => {
    const source = isEditing
      ? (meeting?.participants || []).map((participant) => participant.user).filter(Boolean)
      : participants;

    if (!form.dealId) return source;

    const deal = deals.find((item) => item.id === form.dealId);

    if (!deal) return source;

    const allowed = new Set(
      [deal.entrepreneur?.id, deal.investor?.id].filter(Boolean),
    );

    return source.filter((user) => allowed.has(user.id));
  }, [deals, form.dealId, isEditing, meeting, participants]);

  if (!isOpen) return null;

  const update = (key, value) => {
    setForm((previous) => ({ ...previous, [key]: value }));
    setFieldErrors((previous) => ({ ...previous, [key]: undefined }));
    setSubmitError('');
  };

  const validateField = (field) => () => {
    const message =
      validateMeetingForm(form, { isEditing })[field] || '';
    setFieldErrors((previous) => ({ ...previous, [field]: message || undefined }));
  };

  const updateDeal = (dealId) => {
    const deal = deals.find((item) => item.id === dealId);
    const allowed = deal
      ? new Set([deal.entrepreneur?.id, deal.investor?.id].filter(Boolean))
      : null;

    setForm((previous) => ({
      ...previous,
      dealId,
      participantIds: allowed
        ? previous.participantIds.filter((id) => allowed.has(id))
        : previous.participantIds,
    }));
    setFieldErrors((previous) => ({
      ...previous,
      dealId: undefined,
      participantIds: undefined,
    }));
    setSubmitError('');
  };

  const toggleParticipant = (userId) => {
    setForm((previous) => ({
      ...previous,
      participantIds: previous.participantIds.includes(userId)
        ? previous.participantIds.filter((id) => id !== userId)
        : [...previous.participantIds, userId],
    }));
    setFieldErrors((previous) => ({ ...previous, participantIds: undefined }));
    setSubmitError('');
  };

  const submit = async (event) => {
    event.preventDefault();

    const validation = validateMeetingForm(form, { isEditing });
    setFieldErrors(validation);

    if (Object.keys(validation).length > 0) {
      const focusOrder = [
        ['title', titleRef],
        ['startsAt', startsAtRef],
        ['endsAt', endsAtRef],
        ['timezone', timezoneRef],
        ['meetingType', meetingTypeRef],
        ['location', locationRef],
        ['participantIds', participantsRef],
        ['description', descriptionRef],
        ['agenda', agendaRef],
      ];
      const firstInvalid = focusOrder.find(([field]) => validation[field]);
      firstInvalid?.[1].current?.focus();
      return;
    }

    const payload = {
      title: form.title.trim(),
      description: form.description.trim() || null,
      agenda: form.agenda.trim() || null,
      startsAt: form.startsAt,
      endsAt: form.endsAt,
      timezone: form.timezone,
      meetingType: form.meetingType,
      location: form.location.trim() || null,
      dealId: form.dealId || null,
    };

    if (!isEditing) {
      payload.participantIds = form.participantIds;
    }

    setIsSaving(true);
    setSubmitError('');

    try {
      const response = isEditing
        ? await meetingsApi.update(meeting.id, payload)
        : await meetingsApi.create(payload);

      onSaved?.(normalizeMeeting(response));
      onClose?.();
    } catch (error) {
      const nextFieldErrors = meetingFieldErrors(error);
      setFieldErrors(nextFieldErrors);
      if (Object.keys(nextFieldErrors).length === 0) {
        setSubmitError(meetingErrorMessage(error));
      }
    } finally {
      setIsSaving(false);
    }
  };

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
      <div className="max-h-[92vh] w-full max-w-3xl overflow-y-auto rounded-2xl bg-white shadow-2xl">
        <div className="flex items-start justify-between border-b border-gray-200 px-5 py-4">
          <div>
            <h3 className="text-lg font-semibold text-gray-900">
              {isEditing ? 'Edit meeting' : 'Schedule a meeting'}
            </h3>
            <p className="text-xs text-gray-500">
              {isEditing
                ? 'Changes are recorded in the meeting history. Participants are notified of reschedules.'
                : 'Invite entrepreneurs or investors and choose a time in your timezone.'}
            </p>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="rounded-full p-1 hover:bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
            aria-label="Close meeting form"
          >
            <X size={20} aria-hidden="true" />
          </button>
        </div>

        <form onSubmit={submit} className="space-y-4 px-5 py-4" noValidate>
          {submitError && <FormAlert>{submitError}</FormAlert>}

          <Input
            ref={titleRef}
            label="Meeting title"
            value={form.title}
            onChange={(event) => update('title', event.target.value)}
            onBlur={validateField('title')}
            error={fieldErrors.title}
            placeholder="e.g. Series A intro call"
            maxLength={150}
            fullWidth
            required
            disabled={isSaving}
          />

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <Input
              ref={startsAtRef}
              label="Starts"
              type="datetime-local"
              value={form.startsAt}
              onChange={(event) => update('startsAt', event.target.value)}
              onBlur={validateField('startsAt')}
              error={fieldErrors.startsAt}
              fullWidth
              required
              disabled={isSaving}
            />
            <Input
              ref={endsAtRef}
              label="Ends"
              type="datetime-local"
              value={form.endsAt}
              onChange={(event) => update('endsAt', event.target.value)}
              onBlur={validateField('endsAt')}
              error={fieldErrors.endsAt}
              fullWidth
              required
              disabled={isSaving}
            />
          </div>

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <Select
              ref={timezoneRef}
              label="Timezone"
              value={form.timezone}
              onChange={(event) => update('timezone', event.target.value)}
              onBlur={validateField('timezone')}
              error={fieldErrors.timezone}
              helperText="Wall-clock times above are interpreted in this timezone."
              fullWidth
              required
              disabled={isSaving}
            >
              {timezones.map((zone) => (
                <option key={zone} value={zone}>
                  {zone}
                </option>
              ))}
            </Select>
            <Select
              ref={meetingTypeRef}
              label="Meeting type"
              value={form.meetingType}
              onChange={(event) => update('meetingType', event.target.value)}
              onBlur={validateField('meetingType')}
              error={fieldErrors.meetingType}
              fullWidth
              required
              disabled={isSaving}
            >
              {meetingTypeOptions.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </Select>
          </div>

          <Input
            ref={locationRef}
            label={`${
              form.meetingType === 'virtual'
                ? 'Meeting link or details'
                : form.meetingType === 'phone'
                  ? 'Phone number or dial-in details'
                  : 'Location'
            }${form.meetingType !== 'in_person' ? ' (optional)' : ''}`}
            value={form.location}
            onChange={(event) => update('location', event.target.value)}
            onBlur={validateField('location')}
            error={fieldErrors.location}
            placeholder={
              form.meetingType === 'virtual'
                ? 'e.g. Google Meet link (video calling is not included)'
                : form.meetingType === 'phone'
                  ? 'e.g. +1 555 0100'
                  : 'e.g. 500 Market St, San Francisco'
            }
            maxLength={255}
            fullWidth
            required={form.meetingType === 'in_person'}
            disabled={isSaving}
          />

          <Select
            label="Related deal (optional)"
            value={form.dealId}
            onChange={(event) => updateDeal(event.target.value)}
            onBlur={validateField('dealId')}
            error={fieldErrors.dealId}
            helperText={
              form.dealId ? 'Every participant must belong to the selected deal.' : undefined
            }
            fullWidth
            disabled={isSaving}
          >
            <option value="">No related deal</option>
            {deals.map((deal) => (
              <option key={deal.id} value={deal.id}>
                {deal.title} ({dealStatusLabel(deal.status)})
              </option>
            ))}
          </Select>

          <div>
            <div className="mb-1 flex items-center justify-between">
              <label id="meeting-participants-label" className="block text-sm font-medium text-gray-700">
                Participants
                {!isEditing && <span className="ml-0.5 text-error-500" aria-hidden="true">*</span>}
              </label>
              {!isEditing && (
                <span className="text-xs text-gray-500">
                  {form.participantIds.length} selected
                </span>
              )}
            </div>

            {isEditing ? (
              <div className="space-y-2 rounded-lg border border-gray-200 p-3">
                {(meeting?.participants || []).map((participant) => (
                  <div
                    key={participant.user?.id || participant.user?.email}
                    className="flex items-center justify-between text-sm"
                  >
                    <span className="text-gray-700">{participant.user?.name || 'Participant'}</span>
                    <span className="text-xs capitalize text-gray-500">
                      {participant.invitationStatus}
                    </span>
                  </div>
                ))}
                <p className="text-xs text-gray-500">
                  Participant invitations are managed from the meeting details panel.
                </p>
              </div>
            ) : isLoadingOptions ? (
              <div className="flex items-center gap-2 rounded-lg border border-gray-200 p-3 text-sm text-gray-500">
                <Loader2 size={16} className="animate-spin" />
                Loading eligible participants...
              </div>
            ) : participantOptions.length === 0 ? (
              <p className="rounded-lg border border-gray-200 p-3 text-sm text-gray-500">
                No eligible participants are available. A meeting requires at least one
                entrepreneur or investor participant.
              </p>
            ) : (
              <div
                ref={participantsRef}
                role="group"
                tabIndex={-1}
                aria-labelledby="meeting-participants-label"
                aria-describedby={fieldErrors.participantIds ? 'meeting-participants-error' : undefined}
                aria-invalid={fieldErrors.participantIds ? 'true' : undefined}
                className="max-h-48 space-y-1 overflow-y-auto rounded-lg border border-gray-200 p-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
              >
                {participantOptions.map((user) => (
                  <label
                    key={user.id}
                    className="flex cursor-pointer items-center gap-2 rounded-md px-2 py-1.5 text-sm hover:bg-gray-50"
                  >
                    <input
                      type="checkbox"
                      checked={form.participantIds.includes(user.id)}
                      onChange={() => toggleParticipant(user.id)}
                      className="form-checkbox"
                    />
                    <span className="text-gray-800">{user.name}</span>
                    <span className="text-xs capitalize text-gray-500">{user.role}</span>
                  </label>
                ))}
              </div>
            )}

            <FieldError id="meeting-participants-error">{fieldErrors.participantIds}</FieldError>
            {optionsError && (
              <p className="mt-1.5 text-xs text-gray-500">
                Some participant or deal options could not be loaded: {optionsError}
              </p>
            )}
          </div>

          <Textarea
            ref={descriptionRef}
            label="Description (optional)"
            value={form.description}
            onChange={(event) => update('description', event.target.value)}
            onBlur={validateField('description')}
            error={fieldErrors.description}
            rows={2}
            maxLength={5000}
            placeholder="Context for the participants."
            fullWidth
            disabled={isSaving}
          />

          <Textarea
            ref={agendaRef}
            label="Agenda (optional)"
            value={form.agenda}
            onChange={(event) => update('agenda', event.target.value)}
            onBlur={validateField('agenda')}
            error={fieldErrors.agenda}
            rows={2}
            maxLength={5000}
            placeholder="Topics to cover."
            fullWidth
            disabled={isSaving}
          />

          <div className="flex items-center justify-between border-t border-gray-200 pt-4">
            <p className="text-xs text-gray-500">
              {form.startsAt
                ? `Local date: ${formatViewerShortDate(form.startsAt)}`
                : 'Choose a start time.'}
            </p>
            <div className="flex items-center gap-2">
              <Button type="button" variant="outline" onClick={onClose} disabled={isSaving}>
                Cancel
              </Button>
              <Button type="submit" isLoading={isSaving}>
                {isEditing ? 'Save changes' : 'Schedule meeting'}
              </Button>
            </div>
          </div>
        </form>
      </div>
    </div>
  );
};
