import React, { useCallback, useEffect, useMemo, useState } from 'react';
import {
  AlertCircle,
  Bell,
  Calendar,
  Check,
  CheckCircle,
  Clock,
  Loader2,
  Plus,
  Search,
  Users,
  X,
} from 'lucide-react';
import { MeetingCalendar } from '../../components/calendar/MeetingCalendar';
import { MeetingFormModal } from '../../components/meetings/MeetingFormModal';
import { MeetingDetailsModal } from '../../components/meetings/MeetingDetailsModal';
import { Card, CardBody, CardHeader } from '../../components/ui/Card';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { Input } from '../../components/ui/Input';
import { Avatar } from '../../components/ui/Avatar';
import { useAuth } from '../../context/AuthContext';
import { meetingsApi } from '../../api/meetings';
import { normalizeMeeting } from '../../utils/apiModels';
import {
  formatViewerDate,
  formatViewerTimeRange,
  isMeetingUpcoming,
  meetingCounterpart,
  meetingErrorMessage,
  meetingStatusVariant,
  meetingTypeLabel,
  meetingVisualState,
} from '../../utils/meetings';
import { Link } from 'react-router-dom';

const statusFilters = [
  { value: 'all', label: 'All statuses' },
  { value: 'scheduled', label: 'Scheduled' },
  { value: 'completed', label: 'Completed' },
  { value: 'cancelled', label: 'Cancelled' },
];

const fetchAllMeetings = async () => {
  const all = [];
  let page = 1;
  let lastPage = 1;

  do {
    const response = await meetingsApi.list({ page, per_page: 50 });
    all.push(...(response.data || []));
    lastPage = response.meta?.pagination?.lastPage || 1;
    page += 1;
  } while (page <= lastPage && page <= 10);

  return all.map(normalizeMeeting).filter(Boolean);
};

export const CalendarPage = () => {
  const { user } = useAuth();
  const [meetings, setMeetings] = useState([]);
  const [invitations, setInvitations] = useState([]);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');
  const [reloadKey, setReloadKey] = useState(0);
  const [statusFilter, setStatusFilter] = useState('all');
  const [search, setSearch] = useState('');
  const [visibleCount, setVisibleCount] = useState(20);
  const [respondingId, setRespondingId] = useState('');
  const [detailsId, setDetailsId] = useState(null);
  const [formOpen, setFormOpen] = useState(false);
  const [editingMeeting, setEditingMeeting] = useState(null);
  const [createDate, setCreateDate] = useState(null);

  useEffect(() => {
    let isActive = true;

    const load = async () => {
      setIsLoading(true);
      setError('');

      try {
        const [allMeetings, invitationPage] = await Promise.all([
          fetchAllMeetings(),
          meetingsApi.invitations({ per_page: 50 }),
        ]);

        if (!isActive) return;

        setMeetings(allMeetings);
        setInvitations(
          (invitationPage.data || []).map(normalizeMeeting).filter(Boolean),
        );
      } catch (loadError) {
        if (!isActive) return;
        setError(meetingErrorMessage(loadError));
      } finally {
        if (isActive) setIsLoading(false);
      }
    };

    if (user) {
      load();
    }

    return () => {
      isActive = false;
    };
  }, [user, reloadKey]);

  const refresh = useCallback(() => {
    setReloadKey((value) => value + 1);
  }, []);

  const respond = async (meeting, status) => {
    setRespondingId(meeting.id);
    setSuccess('');
    setError('');

    try {
      await meetingsApi.respond(meeting.id, status);
      setSuccess(`Invitation ${status} for "${meeting.title}".`);
      refresh();
    } catch (respondError) {
      setError(meetingErrorMessage(respondError));
    } finally {
      setRespondingId('');
    }
  };

  const upcomingMeetings = useMemo(
    () => meetings.filter(isMeetingUpcoming),
    [meetings],
  );

  const thisMonthCount = useMemo(() => {
    const now = new Date();

    return meetings.filter((meeting) => {
      const date = new Date(meeting.startsAt);

      return (
        !Number.isNaN(date.getTime()) &&
        date.getMonth() === now.getMonth() &&
        date.getFullYear() === now.getFullYear()
      );
    }).length;
  }, [meetings]);

  const filteredMeetings = useMemo(() => {
    const term = search.trim().toLowerCase();

    return meetings
      .filter((meeting) => statusFilter === 'all' || meeting.status === statusFilter)
      .filter((meeting) => {
        if (!term) return true;

        const counterpart = meetingCounterpart(meeting, user?.id);

        return [meeting.title, meeting.description, meeting.organizer?.name, counterpart?.name]
          .filter(Boolean)
          .some((value) => value.toLowerCase().includes(term));
      })
      .sort((a, b) => new Date(a.startsAt) - new Date(b.startsAt));
  }, [meetings, search, statusFilter, user?.id]);

  const openCreate = (dateKey = null) => {
    setEditingMeeting(null);
    setCreateDate(dateKey);
    setFormOpen(true);
  };

  const openEdit = (meeting) => {
    setDetailsId(null);
    setEditingMeeting(meeting);
    setCreateDate(null);
    setFormOpen(true);
  };

  return (
    <div className="space-y-6 animate-fade-in">
      <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Meeting Calendar</h1>
          <p className="text-gray-600">
            Schedule meetings, respond to invitations, and track your pipeline conversations.
          </p>
        </div>
        <Button leftIcon={<Plus size={18} />} onClick={() => openCreate()}>
          Schedule meeting
        </Button>
      </div>

      {(success || error) && (
        <div className="space-y-2">
          {success && (
            <div className="flex items-start gap-2 rounded-lg border border-success-500/40 bg-success-50 p-3 text-sm text-success-700">
              <CheckCircle size={16} className="mt-0.5 flex-shrink-0" />
              <span>{success}</span>
            </div>
          )}
          {error && (
            <div className="flex items-start gap-2 rounded-lg border border-error-500/40 bg-error-50 p-3 text-sm text-error-700">
              <AlertCircle size={16} className="mt-0.5 flex-shrink-0" />
              <span>{error}</span>
              <button
                type="button"
                onClick={refresh}
                className="ml-auto font-medium underline"
              >
                Retry
              </button>
            </div>
          )}
        </div>
      )}

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
        {[
          {
            label: 'Upcoming Meetings',
            value: upcomingMeetings.length,
            icon: <Calendar size={20} className="text-primary-600" />,
            bg: 'bg-primary-50',
          },
          {
            label: 'Pending Invitations',
            value: invitations.length,
            icon: <Bell size={20} className="text-warning-600" />,
            bg: 'bg-yellow-50',
          },
          {
            label: 'Meetings This Month',
            value: thisMonthCount,
            icon: <CheckCircle size={20} className="text-success-600" />,
            bg: 'bg-green-50',
          },
        ].map((stat) => (
          <Card key={stat.label}>
            <CardBody>
              <div className="flex items-center gap-3">
                <div className={`rounded-lg p-3 ${stat.bg}`}>{stat.icon}</div>
                <div>
                  <p className="text-sm text-gray-500">{stat.label}</p>
                  <p className="text-xl font-bold text-gray-900">{stat.value}</p>
                </div>
              </div>
            </CardBody>
          </Card>
        ))}
      </div>

      {isLoading ? (
        <Card>
          <CardBody className="flex items-center justify-center gap-2 py-16 text-sm text-gray-500">
            <Loader2 size={18} className="animate-spin" />
            Loading calendar...
          </CardBody>
        </Card>
      ) : error && meetings.length === 0 ? (
        <Card>
          <CardBody className="py-12 text-center">
            <AlertCircle size={28} className="mx-auto mb-3 text-error-500" />
            <p className="text-sm text-gray-700">{error}</p>
            <Button variant="outline" className="mt-4" onClick={refresh}>
              Try again
            </Button>
          </CardBody>
        </Card>
      ) : (
        <MeetingCalendar
          meetings={meetings}
          currentUser={user}
          onSelectMeeting={(meeting) => setDetailsId(meeting.id)}
          onCreate={(dateKey) => openCreate(dateKey)}
        />
      )}

      {invitations.length > 0 && (
        <Card>
          <CardHeader>
            <div className="flex items-center gap-2">
              <Bell size={18} className="text-warning-600" />
              <h2 className="text-lg font-semibold text-gray-900">Pending Invitations</h2>
              <Badge variant="warning" size="sm">
                {invitations.length}
              </Badge>
            </div>
          </CardHeader>
          <CardBody className="space-y-3">
            {invitations.map((meeting) => (
              <div
                key={meeting.id}
                className="flex flex-col gap-3 rounded-lg border border-warning-200 bg-warning-50/60 p-3 sm:flex-row sm:items-center sm:justify-between"
              >
                <div className="min-w-0">
                  <button
                    type="button"
                    onClick={() => setDetailsId(meeting.id)}
                    className="truncate text-left text-sm font-semibold text-gray-900 hover:text-primary-700"
                  >
                    {meeting.title}
                  </button>
                  <div className="mt-1 flex flex-wrap items-center gap-2 text-xs text-gray-600">
                    <span className="flex items-center gap-1">
                      <Clock size={12} />
                      {formatViewerDate(meeting.startsAt)} &middot;{' '}
                      {formatViewerTimeRange(meeting.startsAt, meeting.endsAt)}
                    </span>
                    <span className="flex items-center gap-1">
                      <Users size={12} />
                      {meeting.organizer?.name || 'Organizer'}
                    </span>
                    <span>{meeting.timezone}</span>
                  </div>
                </div>
                <div className="flex flex-shrink-0 gap-2">
                  <Button
                    size="sm"
                    variant="success"
                    leftIcon={<Check size={14} />}
                    isLoading={respondingId === meeting.id}
                    onClick={() => respond(meeting, 'accepted')}
                  >
                    Accept
                  </Button>
                  <Button
                    size="sm"
                    variant="outline"
                    leftIcon={<X size={14} />}
                    disabled={respondingId === meeting.id}
                    onClick={() => respond(meeting, 'declined')}
                  >
                    Decline
                  </Button>
                </div>
              </div>
            ))}
          </CardBody>
        </Card>
      )}

      <Card>
        <CardHeader>
          <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
            <div className="flex items-center gap-2">
              <Users size={18} className="text-primary-600" />
              <h2 className="text-lg font-semibold text-gray-900">All Meetings</h2>
              <Badge variant="gray" size="sm">
                {filteredMeetings.length}
              </Badge>
            </div>
            <div className="flex flex-col gap-2 sm:flex-row">
              <div className="w-full sm:w-56">
                <Input
                  placeholder="Search meetings..."
                  value={search}
                  onChange={(event) => setSearch(event.target.value)}
                  startAdornment={<Search size={16} />}
                  fullWidth
                />
              </div>
              <select
                value={statusFilter}
                onChange={(event) => setStatusFilter(event.target.value)}
                className="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/50"
              >
                {statusFilters.map((option) => (
                  <option key={option.value} value={option.value}>
                    {option.label}
                  </option>
                ))}
              </select>
            </div>
          </div>
        </CardHeader>
        <CardBody>
          {filteredMeetings.length === 0 ? (
            <div className="py-12 text-center">
              <Calendar size={32} className="mx-auto mb-3 text-gray-300" />
              <p className="text-sm text-gray-500">
                {meetings.length === 0
                  ? 'You have no meetings yet. Schedule your first meeting to get started.'
                  : 'No meetings match your filters.'}
              </p>
              <Button
                className="mt-4"
                leftIcon={<Plus size={16} />}
                onClick={() => openCreate()}
              >
                Schedule meeting
              </Button>
            </div>
          ) : (
            <>
              <div className="overflow-x-auto">
                <table className="w-full text-sm">
                  <thead>
                    <tr className="border-b border-gray-200">
                      {['Meeting', 'With', 'Date & time', 'Status', ''].map((heading) => (
                        <th
                          key={heading}
                          className="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wider text-gray-500"
                        >
                          {heading}
                        </th>
                      ))}
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-gray-100">
                    {filteredMeetings.slice(0, visibleCount).map((meeting) => {
                      const state = meetingVisualState(meeting);
                      const counterpart = meetingCounterpart(meeting, user?.id);

                      return (
                        <tr key={meeting.id} className="transition-colors hover:bg-gray-50">
                          <td className="px-4 py-3">
                            <button
                              type="button"
                              onClick={() => setDetailsId(meeting.id)}
                              className="text-left font-medium text-gray-900 hover:text-primary-700"
                            >
                              {meeting.title}
                            </button>
                            <p className="mt-0.5 text-xs text-gray-500">
                              {meetingTypeLabel(meeting.meetingType)}
                              {meeting.deal ? ` · ${meeting.deal.title}` : ''}
                            </p>
                          </td>
                          <td className="px-4 py-3">
                            <div className="flex items-center gap-2">
                              <Avatar
                                src={counterpart?.avatarUrl}
                                alt={counterpart?.name || 'Participant'}
                                size="xs"
                              />
                              <span className="text-gray-700">
                                {counterpart?.name || 'No participant'}
                              </span>
                            </div>
                          </td>
                          <td className="px-4 py-3 text-gray-600">
                            <p>{formatViewerDate(meeting.startsAt)}</p>
                            <p className="text-xs text-gray-500">
                              {formatViewerTimeRange(meeting.startsAt, meeting.endsAt)} ·{' '}
                              {meeting.timezone}
                            </p>
                          </td>
                          <td className="px-4 py-3">
                            <Badge variant={state.variant} size="sm">
                              {state.label}
                            </Badge>
                            {meeting.viewerInvitation && (
                              <p className="mt-1 text-[11px] text-gray-500">
                                Invitation: {meeting.viewerInvitation.statusLabel}
                              </p>
                            )}
                          </td>
                          <td className="px-4 py-3 text-right">
                            <Button
                              size="xs"
                              variant="ghost"
                              onClick={() => setDetailsId(meeting.id)}
                            >
                              View
                            </Button>
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>

              {filteredMeetings.length > visibleCount && (
                <div className="mt-4 text-center">
                  <Button
                    variant="outline"
                    size="sm"
                    onClick={() => setVisibleCount((value) => value + 20)}
                  >
                    Show more ({filteredMeetings.length - visibleCount} remaining)
                  </Button>
                </div>
              )}
            </>
          )}
        </CardBody>
      </Card>

      <div className="text-xs text-gray-500">
        Looking for deal context?{' '}
        <Link to="/deals" className="font-medium text-primary-600 hover:text-primary-500">
          Open the deals pipeline
        </Link>
        . Meetings linked to a deal appear here and in the deal details.
      </div>

      <MeetingFormModal
        isOpen={formOpen}
        meeting={editingMeeting}
        initialDate={createDate}
        onClose={() => {
          setFormOpen(false);
          setEditingMeeting(null);
          setCreateDate(null);
        }}
        onSaved={(meeting) => {
          setSuccess(
            editingMeeting
              ? 'Meeting updated. Participants were notified of any reschedule.'
              : `Meeting "${meeting.title}" scheduled. Invitations were sent.`,
          );
          refresh();
        }}
      />

      {detailsId && (
        <MeetingDetailsModal
          isOpen
          meetingId={detailsId}
          currentUser={user}
          onClose={() => setDetailsId(null)}
          onChanged={refresh}
          onEdit={openEdit}
        />
      )}
    </div>
  );
};
