import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Calendar, ChevronRight, Video } from 'lucide-react';
import { Card, CardBody, CardHeader } from '../ui/Card';
import { Badge } from '../ui/Badge';
import { meetingsApi } from '../../api/meetings';
import { normalizeMeeting } from '../../utils/apiModels';
import {
  formatViewerDate,
  formatViewerTimeRange,
  meetingCounterpart,
  meetingErrorMessage,
  meetingStatusVariant,
} from '../../utils/meetings';
import { useAuth } from '../../context/AuthContext';

export const UpcomingMeetingsCard = ({ limit = 3, onCount, className = '' }) => {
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

        if (!isActive) return;

        const items = (response.data || [])
          .map(normalizeMeeting)
          .filter(Boolean)
          .sort((a, b) => new Date(a.startsAt) - new Date(b.startsAt));

        setMeetings(items);
        onCount?.(response.meta?.pagination?.total ?? items.length);
      } catch (loadError) {
        if (!isActive) return;
        setMeetings([]);
        onCount?.(0);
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
    // onCount is an optional callback; reload when the authenticated user changes.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [user?.id]);

  return (
    <Card className={className}>
      <CardHeader className="flex items-center justify-between">
        <div className="flex items-center gap-2">
          <Calendar size={18} className="text-primary-600" />
          <h2 className="text-lg font-medium text-gray-900">Upcoming Meetings</h2>
        </div>
        <Link
          to="/calendar"
          className="flex items-center gap-1 text-sm font-medium text-primary-600 hover:text-primary-500"
        >
          Calendar <ChevronRight size={14} />
        </Link>
      </CardHeader>
      <CardBody className="space-y-3">
        {isLoading ? (
          <p className="py-4 text-sm text-gray-500">Loading upcoming meetings…</p>
        ) : error ? (
          <p className="py-4 text-sm text-error-600">{error}</p>
        ) : meetings.length === 0 ? (
          <div className="py-4 text-center">
            <p className="text-sm text-gray-500">No upcoming meetings.</p>
            <Link
              to="/calendar"
              className="mt-1 inline-block text-sm font-medium text-primary-600 hover:text-primary-500"
            >
              Schedule one
            </Link>
          </div>
        ) : (
          meetings.slice(0, limit).map((meeting) => {
            const counterpart = meetingCounterpart(meeting, user?.id);

            return (
              <div
                key={meeting.id}
                className="rounded-lg border border-gray-200 p-3"
              >
                <div className="flex items-start justify-between gap-2">
                  <p className="line-clamp-2 text-sm font-medium text-gray-900">
                    {meeting.title}
                  </p>
                  <Badge variant={meetingStatusVariant(meeting.status)} size="sm">
                    {meeting.statusLabel || meeting.status}
                  </Badge>
                </div>
                <p className="mt-1 text-xs text-gray-500">
                  {formatViewerDate(meeting.startsAt)} &middot;{' '}
                  {formatViewerTimeRange(meeting.startsAt, meeting.endsAt)}
                </p>
                {counterpart && (
                  <p className="mt-0.5 text-xs text-gray-500">
                    With {counterpart.name}
                  </p>
                )}
                {meeting.meetingType === 'virtual' &&
                  meeting.room?.status !== 'ended' &&
                  (meeting.isOrganizer || meeting.viewerInvitation?.status === 'accepted') && (
                    <Link
                      to={`/video-call/${encodeURIComponent(meeting.id)}`}
                      className="mt-2 inline-flex items-center gap-1 text-xs font-medium text-primary-600 hover:text-primary-500"
                    >
                      <Video size={12} />
                      {meeting.room?.status === 'active' ? 'Join video room' : 'Open video room'}
                    </Link>
                  )}
              </div>
            );
          })
        )}
      </CardBody>
    </Card>
  );
};
