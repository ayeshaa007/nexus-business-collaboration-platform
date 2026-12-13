import React, { useMemo, useState } from 'react';
import {
  addDays,
  addMonths,
  addWeeks,
  eachDayOfInterval,
  endOfMonth,
  endOfWeek,
  format,
  isSameMonth,
  isToday,
  startOfMonth,
  startOfWeek,
  subMonths,
} from 'date-fns';
import { Calendar, ChevronLeft, ChevronRight, Clock, Plus, Users } from 'lucide-react';
import { Avatar } from '../ui/Avatar';
import { Badge } from '../ui/Badge';
import { Button } from '../ui/Button';
import { Card, CardBody, CardHeader } from '../ui/Card';
import {
  formatViewerTime,
  meetingDateKey,
  meetingVisualState,
} from '../../utils/meetings';

const DAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
const VIEWS = [
  { value: 'month', label: 'Month' },
  { value: 'week', label: 'Week' },
  { value: 'day', label: 'Day' },
];

const sortMeetings = (items) =>
  [...items].sort((a, b) => new Date(a.startsAt) - new Date(b.startsAt));

const counterpartFor = (meeting, viewerId) => {
  if (!meeting) return null;

  if (meeting.isOrganizer || meeting.organizer?.id === viewerId) {
    return meeting.participants?.find((participant) => participant.user)?.user || null;
  }

  return meeting.organizer || null;
};

const MeetingChip = ({ meeting, onClick, compact = false }) => {
  const state = meetingVisualState(meeting);

  return (
    <button
      type="button"
      onClick={(event) => {
        event.stopPropagation();
        onClick?.(meeting);
      }}
      className={`w-full truncate rounded border px-1.5 py-0.5 text-left text-[11px] font-medium transition hover:opacity-80 ${state.chip}`}
      title={`${meeting.title} · ${formatViewerTime(meeting.startsAt)}`}
    >
      {!compact && (
        <span className="mr-1 font-normal opacity-75">
          {formatViewerTime(meeting.startsAt)}
        </span>
      )}
      {meeting.title}
    </button>
  );
};

export const MeetingCalendar = ({
  meetings = [],
  onSelectMeeting,
  onCreate,
  currentUser,
  className = '',
}) => {
  const today = new Date();
  const [cursor, setCursor] = useState(today);
  const [view, setView] = useState('month');
  const [selectedDate, setSelectedDate] = useState(meetingDateKey(today));

  const meetingsByDay = useMemo(() => {
    const map = new Map();

    meetings.forEach((meeting) => {
      const key = meetingDateKey(meeting.startsAt);

      if (!key) return;

      if (!map.has(key)) map.set(key, []);
      map.get(key).push(meeting);
    });

    map.forEach((items, key) => map.set(key, sortMeetings(items)));

    return map;
  }, [meetings]);

  const meetingsOn = (date) => meetingsByDay.get(meetingDateKey(date)) || [];

  const monthStart = startOfMonth(cursor);
  const monthEnd = endOfMonth(cursor);
  const gridStart = startOfWeek(monthStart, { weekStartsOn: 0 });
  const gridEnd = endOfWeek(monthEnd, { weekStartsOn: 0 });
  const monthDays = eachDayOfInterval({ start: gridStart, end: gridEnd });

  const weekStart = startOfWeek(cursor, { weekStartsOn: 0 });
  const weekDays = eachDayOfInterval({
    start: weekStart,
    end: endOfWeek(cursor, { weekStartsOn: 0 }),
  });

  const title = useMemo(() => {
    if (view === 'month') return format(cursor, 'MMMM yyyy');
    if (view === 'week') {
      return `${format(weekStart, 'MMM d')} – ${format(addDays(weekStart, 6), 'MMM d, yyyy')}`;
    }
    return format(cursor, 'EEEE, MMM d, yyyy');
  }, [cursor, view, weekStart]);

  const step = (direction) => {
    if (view === 'month') setCursor((value) => addMonths(value, direction));
    else if (view === 'week') setCursor((value) => addWeeks(value, direction));
    else setCursor((value) => addDays(value, direction));
  };

  const goToday = () => {
    const now = new Date();
    setCursor(now);
    setSelectedDate(meetingDateKey(now));
  };

  const selectedMeetings = meetingsByDay.get(selectedDate) || [];
  const selectedDateObj = new Date(`${selectedDate}T12:00:00`);

  return (
    <div className={`grid grid-cols-1 gap-6 lg:grid-cols-3 ${className}`}>
      <div className="lg:col-span-2">
        <Card>
          <CardHeader className="flex flex-wrap items-center justify-between gap-2">
            <div className="flex items-center gap-2">
              <button
                type="button"
                onClick={() => step(-1)}
                className="rounded-full p-1 hover:bg-gray-100"
                aria-label="Previous"
              >
                <ChevronLeft size={20} />
              </button>
              <button
                type="button"
                onClick={() => step(1)}
                className="rounded-full p-1 hover:bg-gray-100"
                aria-label="Next"
              >
                <ChevronRight size={20} />
              </button>
              <h2 className="text-lg font-semibold text-gray-900">{title}</h2>
            </div>

            <div className="flex items-center gap-2">
              <Button size="sm" variant="outline" onClick={goToday}>
                Today
              </Button>
              <div className="flex rounded-md border border-gray-300 p-0.5">
                {VIEWS.map((item) => (
                  <button
                    key={item.value}
                    type="button"
                    onClick={() => setView(item.value)}
                    className={`rounded px-2 py-1 text-xs font-medium transition ${
                      view === item.value
                        ? 'bg-primary-600 text-white'
                        : 'text-gray-600 hover:bg-gray-100'
                    }`}
                  >
                    {item.label}
                  </button>
                ))}
              </div>
            </div>
          </CardHeader>

          <CardBody className="p-4">
            {view === 'month' && (
              <>
                <div className="mb-2 grid grid-cols-7">
                  {DAYS.map((day) => (
                    <div
                      key={day}
                      className="py-1 text-center text-xs font-semibold text-gray-500"
                    >
                      {day}
                    </div>
                  ))}
                </div>
                <div className="grid grid-cols-7 gap-1">
                  {monthDays.map((day) => {
                    const key = meetingDateKey(day);
                    const dayMeetings = meetingsByDay.get(key) || [];
                    const inMonth = isSameMonth(day, cursor);
                    const selected = key === selectedDate;

                    return (
                      <div
                        key={key}
                        role="button"
                        tabIndex={0}
                        onClick={() => setSelectedDate(key)}
                        onKeyDown={(event) => {
                          if (event.key === 'Enter' || event.key === ' ') {
                            event.preventDefault();
                            setSelectedDate(key);
                          }
                        }}
                        className={`flex min-h-[84px] cursor-pointer flex-col rounded-lg border p-1 text-left transition ${
                          selected
                            ? 'border-primary-500 bg-primary-50'
                            : 'border-transparent hover:border-gray-200 hover:bg-gray-50'
                        } ${inMonth ? 'text-gray-700' : 'text-gray-300'}`}
                      >
                        <span
                          className={`mb-1 flex h-6 w-6 items-center justify-center rounded-full text-xs font-semibold ${
                            isToday(day)
                              ? 'bg-primary-600 text-white'
                              : selected
                                ? 'bg-primary-100 text-primary-700'
                                : ''
                          }`}
                        >
                          {format(day, 'd')}
                        </span>
                        <div className="space-y-0.5">
                          {dayMeetings.slice(0, 2).map((meeting) => (
                            <MeetingChip
                              key={meeting.id}
                              meeting={meeting}
                              onClick={onSelectMeeting}
                            />
                          ))}
                          {dayMeetings.length > 2 && (
                            <p className="px-1 text-[10px] text-gray-500">
                              +{dayMeetings.length - 2} more
                            </p>
                          )}
                        </div>
                      </div>
                    );
                  })}
                </div>
              </>
            )}

            {view === 'week' && (
              <div className="grid grid-cols-1 gap-2 sm:grid-cols-7">
                {weekDays.map((day) => {
                  const key = meetingDateKey(day);
                  const dayMeetings = meetingsByDay.get(key) || [];
                  const selected = key === selectedDate;

                  return (
                    <div
                      key={key}
                      className={`min-h-[180px] rounded-lg border p-2 ${
                        selected ? 'border-primary-400 bg-primary-50' : 'border-gray-200'
                      }`}
                    >
                      <button
                        type="button"
                        onClick={() => setSelectedDate(key)}
                        className="mb-2 w-full text-left"
                      >
                        <p className="text-[11px] font-semibold uppercase text-gray-500">
                          {format(day, 'EEE')}
                        </p>
                        <p
                          className={`text-sm font-semibold ${
                            isToday(day) ? 'text-primary-600' : 'text-gray-900'
                          }`}
                        >
                          {format(day, 'MMM d')}
                        </p>
                      </button>
                      <div className="space-y-1">
                        {dayMeetings.map((meeting) => (
                          <MeetingChip
                            key={meeting.id}
                            meeting={meeting}
                            onClick={onSelectMeeting}
                          />
                        ))}
                        {dayMeetings.length === 0 && (
                          <p className="text-[11px] text-gray-400">No meetings</p>
                        )}
                      </div>
                    </div>
                  );
                })}
              </div>
            )}

            {view === 'day' && (
              <div className="space-y-2">
                {(meetingsByDay.get(meetingDateKey(cursor)) || []).length === 0 ? (
                  <div className="py-16 text-center">
                    <Calendar size={32} className="mx-auto mb-3 text-gray-300" />
                    <p className="text-sm text-gray-500">No meetings on this day.</p>
                    <Button
                      size="sm"
                      className="mt-3"
                      leftIcon={<Plus size={14} />}
                      onClick={() => onCreate?.(meetingDateKey(cursor))}
                    >
                      Schedule a meeting
                    </Button>
                  </div>
                ) : (
                  (meetingsByDay.get(meetingDateKey(cursor)) || []).map((meeting) => {
                    const state = meetingVisualState(meeting);
                    const counterpart = counterpartFor(meeting, currentUser?.id);

                    return (
                      <button
                        key={meeting.id}
                        type="button"
                        onClick={() => onSelectMeeting?.(meeting)}
                        className={`flex w-full items-start gap-3 rounded-lg border p-3 text-left transition hover:opacity-90 ${state.chip}`}
                      >
                        <div className="w-20 flex-shrink-0 text-xs font-semibold">
                          {formatViewerTime(meeting.startsAt)}
                        </div>
                        <div className="min-w-0 flex-1">
                          <p className="truncate text-sm font-semibold">{meeting.title}</p>
                          <p className="mt-0.5 text-xs opacity-80">
                            {formatViewerTime(meeting.startsAt)} –{' '}
                            {formatViewerTime(meeting.endsAt)}
                          </p>
                          {counterpart && (
                            <p className="mt-0.5 text-xs opacity-80">
                              With {counterpart.name}
                            </p>
                          )}
                        </div>
                        <Badge variant={state.variant} size="sm">
                          {state.label}
                        </Badge>
                      </button>
                    );
                  })
                )}
              </div>
            )}

            <div className="mt-4 flex flex-wrap gap-4 border-t border-gray-100 pt-4 text-xs text-gray-500">
              {[
                ['Scheduled', 'bg-primary-500'],
                ['Pending', 'bg-warning-500'],
                ['Accepted', 'bg-success-500'],
                ['Declined', 'bg-error-500'],
                ['Completed', 'bg-secondary-500'],
                ['Cancelled', 'bg-gray-400'],
              ].map(([label, color]) => (
                <span key={label} className="flex items-center gap-1.5">
                  <span className={`inline-block h-2.5 w-2.5 rounded-full ${color}`} />
                  {label}
                </span>
              ))}
            </div>
          </CardBody>
        </Card>
      </div>

      <div className="space-y-4">
        <Card>
          <CardHeader className="flex items-center justify-between">
            <div className="flex items-center gap-2">
              <Calendar size={16} className="text-primary-600" />
              <span className="font-semibold text-gray-900">
                {format(selectedDateObj, 'EEEE, MMM d')}
              </span>
            </div>
            <Button
              size="sm"
              leftIcon={<Plus size={14} />}
              onClick={() => onCreate?.(selectedDate)}
            >
              New
            </Button>
          </CardHeader>
          <CardBody className="space-y-3">
            {selectedMeetings.length === 0 ? (
              <div className="py-8 text-center">
                <Clock size={28} className="mx-auto mb-2 text-gray-300" />
                <p className="text-sm text-gray-500">No meetings on this day.</p>
                <p className="mt-1 text-xs text-gray-400">
                  Use “New” to schedule one for this date.
                </p>
              </div>
            ) : (
              selectedMeetings.map((meeting) => {
                const state = meetingVisualState(meeting);
                const counterpart = counterpartFor(meeting, currentUser?.id);

                return (
                  <button
                    key={meeting.id}
                    type="button"
                    onClick={() => onSelectMeeting?.(meeting)}
                    className="w-full rounded-lg border border-gray-200 p-3 text-left transition hover:border-primary-300 hover:bg-primary-50/40"
                  >
                    <div className="flex items-start justify-between gap-2">
                      <p className="text-sm font-semibold text-gray-900">{meeting.title}</p>
                      <Badge variant={state.variant} size="sm">
                        {state.label}
                      </Badge>
                    </div>
                    <div className="mt-1 flex items-center gap-1 text-xs text-gray-500">
                      <Clock size={12} />
                      {formatViewerTime(meeting.startsAt)} –{' '}
                      {formatViewerTime(meeting.endsAt)}
                    </div>
                    <div className="mt-1.5 flex items-center gap-2">
                      {counterpart ? (
                        <>
                          <Avatar
                            src={counterpart.avatarUrl}
                            alt={counterpart.name || 'Participant'}
                            size="xs"
                          />
                          <span className="text-xs text-gray-600">{counterpart.name}</span>
                        </>
                      ) : (
                        <span className="flex items-center gap-1 text-xs text-gray-500">
                          <Users size={12} /> {meeting.participantCount} participants
                        </span>
                      )}
                    </div>
                  </button>
                );
              })
            )}
          </CardBody>
        </Card>
      </div>
    </div>
  );
};
