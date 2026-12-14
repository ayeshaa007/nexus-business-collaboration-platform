import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { AlertCircle, Calendar, Clock, Loader2, ShieldCheck, Users, Video } from 'lucide-react';
import { Card, CardBody, CardHeader } from '../../components/ui/Card';
import { Avatar } from '../../components/ui/Avatar';
import { Button } from '../../components/ui/Button';
import { Badge } from '../../components/ui/Badge';
import { useAuth } from '../../context/AuthContext';
import { meetingsApi } from '../../api/meetings';
import { normalizeMeeting } from '../../utils/apiModels';
import {
  formatViewerDate,
  formatViewerTimeRange,
  meetingCounterpart,
  meetingErrorMessage,
  meetingVisualState,
} from '../../utils/meetings';

const roomBadge = (room) => {
  if (!room) return { label: 'Not started', variant: 'gray' };

  if (room.status === 'active') {
    return { label: 'Live now', variant: 'success' };
  }

  return { label: 'Ended', variant: 'gray' };
};

export const VideoCallPage = () => {
  const { user } = useAuth();
  const [meetings, setMeetings] = useState([]);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    let isActive = true;

    const load = async () => {
      setIsLoading(true);
      setError('');

      try {
        const response = await meetingsApi.list({
          upcoming: true,
          status: 'scheduled',
          per_page: 20,
        });

        if (isActive) {
          setMeetings((response.data || []).map(normalizeMeeting).filter(Boolean));
        }
      } catch (loadError) {
        if (isActive) setError(meetingErrorMessage(loadError));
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
  }, [user]);

  const confirmedMeetings = meetings.filter(
    (meeting) =>
      meeting.meetingType === 'virtual' &&
      (meeting.isOrganizer || meeting.viewerInvitation?.status === 'accepted'),
  );

  const liveMeetings = confirmedMeetings.filter((meeting) => meeting.room?.status === 'active');
  const otherMeetings = confirmedMeetings.filter((meeting) => meeting.room?.status !== 'active');

  return (
    <div className="animate-fade-in space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-gray-900">Video Calls</h1>
        <p className="text-gray-600">
          Join the secure video rooms attached to your confirmed virtual meetings.
        </p>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div className="space-y-4 lg:col-span-2">
          <Card>
            <CardHeader className="flex items-center justify-between">
              <div className="flex items-center gap-2">
                <Calendar size={18} className="text-primary-600" />
                <h2 className="text-lg font-semibold text-gray-900">Confirmed Virtual Meetings</h2>
              </div>
              <Link
                to="/calendar"
                className="text-sm font-medium text-primary-600 hover:text-primary-500"
              >
                Calendar
              </Link>
            </CardHeader>
            <CardBody>
              {isLoading ? (
                <div className="flex items-center justify-center gap-2 py-10 text-sm text-gray-500">
                  <Loader2 size={18} className="animate-spin" />
                  Loading scheduled meetings...
                </div>
              ) : error ? (
                <div className="py-10 text-center">
                  <AlertCircle size={28} className="mx-auto mb-2 text-error-500" />
                  <p className="text-sm text-gray-700">{error}</p>
                </div>
              ) : confirmedMeetings.length === 0 ? (
                <div className="py-10 text-center text-gray-400">
                  <Video size={36} className="mx-auto mb-3" />
                  <p>No confirmed virtual meetings yet. Check your Calendar page.</p>
                </div>
              ) : (
                <div className="space-y-4">
                  {liveMeetings.length > 0 && (
                    <div className="space-y-2">
                      <p className="text-xs font-semibold uppercase tracking-wide text-success-700">
                        Live now
                      </p>
                      {liveMeetings.map((meeting) => (
                        <MeetingRow key={meeting.id} meeting={meeting} user={user} live />
                      ))}
                    </div>
                  )}

                  {otherMeetings.length > 0 && (
                    <div className="space-y-2">
                      <p className="text-xs font-semibold uppercase tracking-wide text-gray-500">
                        Scheduled
                      </p>
                      {otherMeetings.map((meeting) => (
                        <MeetingRow key={meeting.id} meeting={meeting} user={user} />
                      ))}
                    </div>
                  )}
                </div>
              )}
            </CardBody>
          </Card>

          <Card>
            <CardHeader>
              <div className="flex items-center gap-2">
                <ShieldCheck size={18} className="text-primary-600" />
                <h2 className="text-lg font-semibold text-gray-900">Secure Rooms</h2>
              </div>
            </CardHeader>
            <CardBody className="space-y-2 text-sm text-gray-600">
              <p>
                Rooms are attached to scheduled meetings. Only the organizer and participants with
                an accepted invitation can enter.
              </p>
              <p>
                Each entry issues a short-lived room token, and media is sent directly between
                browsers over WebRTC. Knowing a meeting or room ID is not enough to join.
              </p>
            </CardBody>
          </Card>
        </div>

        <div className="space-y-4">
          <Card>
            <CardHeader>
              <h2 className="text-lg font-semibold text-gray-900">How It Works</h2>
            </CardHeader>
            <CardBody className="space-y-4">
              {[
                {
                  icon: <Calendar size={18} className="text-primary-600" />,
                  title: 'Accept the invitation',
                  desc: 'Confirm the meeting from the Calendar or meeting details before joining.',
                },
                {
                  icon: <Video size={18} className="text-primary-600" />,
                  title: 'Open the room',
                  desc: 'The organizer starts the room; accepted participants can then join.',
                },
                {
                  icon: <Users size={18} className="text-primary-600" />,
                  title: 'Collaborate',
                  desc: 'Use camera, microphone and screen sharing once the call is connected.',
                },
              ].map((step) => (
                <div key={step.title} className="flex items-start gap-3">
                  <div className="flex-shrink-0 rounded-lg bg-primary-50 p-2">{step.icon}</div>
                  <div>
                    <p className="text-sm font-medium text-gray-900">{step.title}</p>
                    <p className="mt-0.5 text-xs text-gray-500">{step.desc}</p>
                  </div>
                </div>
              ))}
            </CardBody>
          </Card>

          <Card>
            <CardBody className="text-center py-6">
              <Clock size={32} className="mx-auto mb-3 text-primary-400" />
              <p className="mb-1 text-sm font-medium text-gray-700">Joining window</p>
              <p className="text-xs text-gray-500">
                Rooms open shortly before the scheduled start and close after the meeting ends.
                Instant calls are not supported; every call must belong to a scheduled meeting.
              </p>
            </CardBody>
          </Card>
        </div>
      </div>
    </div>
  );
};

const MeetingRow = ({ meeting, user, live = false }) => {
  const counterpart = meetingCounterpart(meeting, user?.id);
  const state = meetingVisualState(meeting);
  const room = roomBadge(meeting.room);

  return (
    <div
      className={`flex flex-wrap items-center justify-between gap-3 rounded-xl border p-4 transition-colors ${
        live ? 'border-success-200 bg-success-50/40' : 'border-gray-200 hover:bg-gray-50'
      }`}
    >
      <div className="flex min-w-0 items-center gap-3">
        <Avatar
          src={counterpart?.avatarUrl}
          alt={counterpart?.name || 'Participant'}
          size="md"
        />
        <div className="min-w-0">
          <p className="truncate font-medium text-gray-900">{meeting.title}</p>
          <p className="text-sm text-gray-500">
            {formatViewerDate(meeting.startsAt)} · {formatViewerTimeRange(meeting.startsAt, meeting.endsAt)}
          </p>
          {counterpart && (
            <p className="mt-0.5 text-xs text-gray-400">With {counterpart.name}</p>
          )}
        </div>
      </div>
      <div className="flex flex-wrap items-center gap-2">
        <Badge variant={room.variant} size="sm">
          {room.label}
        </Badge>
        <Badge variant={state.variant} size="sm">
          {state.label}
        </Badge>
        <Link to={`/video-call/${encodeURIComponent(meeting.id)}`}>
          <Button size="sm" leftIcon={<Video size={14} />} disabled={meeting.room?.status === 'ended'}>
            {meeting.room?.status === 'active'
              ? 'Join room'
              : meeting.isOrganizer
                ? 'Start room'
                : 'Open room'}
          </Button>
        </Link>
      </div>
    </div>
  );
};
