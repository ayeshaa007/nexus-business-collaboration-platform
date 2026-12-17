import React, { useCallback, useEffect, useRef, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import {
  AlertCircle,
  ArrowLeft,
  Calendar,
  Clock,
  Loader2,
  Mic,
  MicOff,
  ShieldCheck,
  Users,
  Video,
  VideoOff,
} from 'lucide-react';
import { VideoCall } from '../../components/videocall/VideoCall';
import { Avatar } from '../../components/ui/Avatar';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { Card, CardBody, CardHeader } from '../../components/ui/Card';
import { useAuth } from '../../context/AuthContext';
import { meetingRoomsApi, meetingsApi } from '../../api/meetings';
import { normalizeMeeting, normalizeMeetingRoomInfo } from '../../utils/apiModels';
import {
  formatViewerDate,
  formatViewerDateTime,
  formatViewerTimeRange,
  invitationStatusLabel,
  meetingErrorMessage,
  meetingStatusVariant,
} from '../../utils/meetings';
import {
  isRoomWindowOpen,
  mediaErrorMessage,
  meetingRoomErrorMessage,
} from '../../utils/videoCall';

export const MeetingRoomPage = () => {
  const { meetingId } = useParams();
  const { user } = useAuth();
  const navigate = useNavigate();

  const [meeting, setMeeting] = useState(null);
  const [roomInfo, setRoomInfo] = useState(null);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState('');
  const [notice, setNotice] = useState('');
  const [isJoining, setIsJoining] = useState(false);
  const [call, setCall] = useState(null);
  const [localStream, setLocalStream] = useState(null);
  const [mediaError, setMediaError] = useState('');
  const [mediaBusy, setMediaBusy] = useState(false);
  const [micOn, setMicOn] = useState(true);
  const [camOn, setCamOn] = useState(true);
  const previewRef = useRef(null);
  const streamRef = useRef(null);
  const pollRef = useRef(null);

  const stopLocalMedia = useCallback(() => {
    streamRef.current?.getTracks().forEach((track) => track.stop());
    streamRef.current = null;
    setLocalStream(null);
  }, []);

  const load = useCallback(async () => {
    if (!meetingId) return;

    setIsLoading(true);
    setError('');

    try {
      const [meetingResponse, roomResponse] = await Promise.all([
        meetingsApi.show(meetingId),
        meetingRoomsApi.show(meetingId),
      ]);

      setMeeting(normalizeMeeting(meetingResponse));
      setRoomInfo(normalizeMeetingRoomInfo(roomResponse));
    } catch (loadError) {
      setError(meetingRoomErrorMessage(loadError));
    } finally {
      setIsLoading(false);
    }
  }, [meetingId]);

  const refreshRoom = useCallback(async (force = false) => {
    if (!meetingId || (call && !force)) return;

    try {
      const response = await meetingRoomsApi.show(meetingId);
      setRoomInfo(normalizeMeetingRoomInfo(response));
    } catch (refreshError) {
      if (refreshError.status === 401 || refreshError.status === 403) {
        setError(meetingErrorMessage(refreshError));
      }
    }
  }, [call, meetingId]);

  useEffect(() => {
    load();
  }, [load]);

  useEffect(() => {
    if (!meeting || call || roomInfo?.room) return undefined;

    pollRef.current = window.setInterval(refreshRoom, 4000);

    return () => {
      if (pollRef.current) window.clearInterval(pollRef.current);
    };
  }, [call, meeting, refreshRoom, roomInfo?.room]);

  useEffect(() => {
    if (!previewRef.current) return;

    previewRef.current.srcObject = localStream || null;

    if (localStream) {
      previewRef.current.play().catch(() => {});
    }
  }, [localStream]);

  useEffect(
    () => () => {
      if (pollRef.current) window.clearInterval(pollRef.current);
      stopLocalMedia();
    },
    [stopLocalMedia],
  );

  const prepareMedia = async ({ audio = micOn, video = camOn } = {}) => {
    setMediaBusy(true);
    setMediaError('');

    try {
      if (!navigator.mediaDevices?.getUserMedia) {
        throw new Error('Media devices are not supported by this browser.');
      }

      const stream = await new Promise((resolve, reject) => {
        let settled = false;
        const timer = window.setTimeout(() => {
          if (settled) return;
          settled = true;
          reject(Object.assign(new Error('Media request timed out.'), { name: 'TimeoutError' }));
        }, 15000);

        navigator.mediaDevices
          .getUserMedia({ audio, video })
          .then((result) => {
            if (settled) {
              result.getTracks().forEach((track) => track.stop());
              return;
            }

            settled = true;
            window.clearTimeout(timer);
            resolve(result);
          })
          .catch((error) => {
            if (settled) return;
            settled = true;
            window.clearTimeout(timer);
            reject(error);
          });
      });

      streamRef.current?.getTracks().forEach((track) => track.stop());
      streamRef.current = stream;
      setLocalStream(stream);
      setMicOn(stream.getAudioTracks().some((track) => track.enabled));
      setCamOn(stream.getVideoTracks().some((track) => track.enabled));

      return stream;
    } catch (permissionError) {
      setMediaError(mediaErrorMessage(permissionError));
      return null;
    } finally {
      setMediaBusy(false);
    }
  };

  const togglePreviewMic = () => {
    const tracks = streamRef.current?.getAudioTracks() || [];
    const next = !micOn;
    tracks.forEach((track) => {
      track.enabled = next;
    });
    setMicOn(next);
  };

  const togglePreviewCamera = () => {
    const tracks = streamRef.current?.getVideoTracks() || [];
    const next = !camOn;
    tracks.forEach((track) => {
      track.enabled = next;
    });
    setCamOn(next);
  };

  const joinRoom = async ({ withMedia = true } = {}) => {
    if (!meeting || isJoining) return;

    setIsJoining(true);
    setError('');
    setNotice('');

    try {
      let stream = localStream;

      if (withMedia && !stream) {
        stream = await prepareMedia();
      }

      const state = roomInfo || (await meetingRoomsApi.show(meeting.id));
      const info = normalizeMeetingRoomInfo(state);

      if (!info.room) {
        if (!info.access?.canStart) {
          throw Object.assign(
            new Error('The organizer has not started this meeting room yet.'),
            { status: 409 },
          );
        }

        await meetingRoomsApi.start(meeting.id);
      }

      const payload = await meetingRoomsApi.join(meeting.id);
      setCall(payload);
      setRoomInfo((previous) => ({
        ...(previous || {}),
        room: payload.room,
        access: previous?.access || {},
      }));
      setMicOn(Boolean(stream?.getAudioTracks().some((track) => track.enabled)));
      setCamOn(Boolean(stream?.getVideoTracks().some((track) => track.enabled)));
    } catch (joinError) {
      setError(meetingRoomErrorMessage(joinError));
      if (joinError.status === 409 || joinError.status === 422) {
        refreshRoom();
      }
    } finally {
      setIsJoining(false);
    }
  };

  const leaveCall = async () => {
    stopLocalMedia();
    setCall(null);
    setNotice('You left the meeting room. You can rejoin while it remains open.');
    await refreshRoom(true);
  };

  const endCall = async () => {
    stopLocalMedia();
    setCall(null);
    setNotice('The meeting room was ended for everyone.');
    navigate('/video-call');
  };

  const enableMediaInCall = async () => {
    const stream = await prepareMedia({ audio: true, video: true });

    if (stream) {
      setMicOn(stream.getAudioTracks().some((track) => track.enabled));
      setCamOn(stream.getVideoTracks().some((track) => track.enabled));
    }

    return stream;
  };

  if (isLoading) {
    return (
      <div className="flex min-h-[50vh] items-center justify-center gap-2 text-sm text-gray-500">
        <Loader2 size={18} className="animate-spin" />
        Loading meeting room…
      </div>
    );
  }

  if (!meeting) {
    return (
      <div className="mx-auto max-w-xl py-12">
        <Card>
          <CardBody className="space-y-4 text-center">
            <AlertCircle size={32} className="mx-auto text-error-500" />
            <p className="text-sm text-gray-700">{error || 'Meeting room unavailable.'}</p>
            <Button variant="outline" onClick={() => navigate('/video-call')}>
              Back to video calls
            </Button>
          </CardBody>
        </Card>
      </div>
    );
  }

  if (call) {
    return (
      <div className="space-y-4">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <div>
            <p className="text-sm text-gray-500">{meeting.title}</p>
            <h1 className="text-xl font-bold text-gray-900">Meeting room</h1>
          </div>
          <Link
            to="/video-call"
            className="inline-flex items-center gap-1 text-sm font-medium text-primary-600 hover:text-primary-500"
          >
            <ArrowLeft size={14} /> All calls
          </Link>
        </div>

        {mediaError && (
          <div className="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
            {mediaError}
          </div>
        )}

        <VideoCall
          meeting={meeting}
          room={call.room}
          session={{ ...call.session, token: call.session?.token }}
          participants={call.participants}
          iceServers={call.iceServers}
          initialCursor={call.signalCursor}
          localStream={localStream}
          viewer={user}
          isOrganizer={Boolean(meeting.isOrganizer)}
          onLeave={leaveCall}
          onEnd={endCall}
          onEnableMedia={enableMediaInCall}
          onRoomEnded={async (message) => {
            setNotice(message || 'The meeting room ended.');
            setCall(null);
            stopLocalMedia();
            await refreshRoom(true);
          }}
        />
      </div>
    );
  }

  const room = roomInfo?.room;
  const access = roomInfo?.access || {};
  const withinWindow = roomInfo ? isRoomWindowOpen(roomInfo) : false;
  const viewerAccepted =
    meeting.isOrganizer || meeting.viewerInvitation?.status === 'accepted';
  const roomEnded = room?.status === 'ended';
  const canJoinNow =
    meeting.status === 'scheduled' &&
    meeting.meetingType === 'virtual' &&
    viewerAccepted &&
    withinWindow &&
    !roomEnded;
  const canStartNow = access.canStart && withinWindow && !roomEnded;

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <Link
            to="/video-call"
            className="mb-2 inline-flex items-center gap-1 text-sm font-medium text-primary-600 hover:text-primary-500"
          >
            <ArrowLeft size={14} /> Video calls
          </Link>
          <h1 className="text-2xl font-bold text-gray-900">{meeting.title}</h1>
          <p className="mt-1 text-sm text-gray-500">
            {formatViewerDate(meeting.startsAt)} · {formatViewerTimeRange(meeting.startsAt, meeting.endsAt)}
          </p>
        </div>
        <Badge variant={meetingStatusVariant(meeting.status)}>
          {meeting.statusLabel || meeting.status}
        </Badge>
      </div>

      {notice && (
        <div className="rounded-lg border border-success-200 bg-success-50 px-3 py-2 text-sm text-success-700">
          {notice}
        </div>
      )}

      {error && (
        <div className="flex items-start gap-2 rounded-lg border border-error-200 bg-error-50 px-3 py-2 text-sm text-error-700">
          <AlertCircle size={16} className="mt-0.5 flex-shrink-0" />
          <span>{error}</span>
        </div>
      )}

      <div className="grid gap-5 lg:grid-cols-3">
        <Card className="lg:col-span-2">
          <CardHeader className="flex items-center justify-between">
            <h2 className="text-lg font-semibold text-gray-900">Pre-join preview</h2>
            <span className="text-xs text-gray-500">
              {localStream ? 'Devices ready' : 'Media is optional'}
            </span>
          </CardHeader>
          <CardBody className="space-y-3">
            <div className="relative flex min-h-[260px] items-center justify-center overflow-hidden rounded-xl bg-gray-900">
              <video
                ref={previewRef}
                autoPlay
                playsInline
                muted
                className={`h-full min-h-[260px] w-full object-cover ${
                  camOn ? '' : 'hidden'
                }`}
              />
              {!camOn && (
                <div className="absolute inset-0 flex flex-col items-center justify-center text-center">
                  <div className="flex h-20 w-20 items-center justify-center rounded-full bg-primary-600 text-2xl font-bold text-white">
                    {(user?.name || 'You')
                      .split(/\s+/)
                      .filter(Boolean)
                      .slice(0, 2)
                      .map((part) => part[0]?.toUpperCase())
                      .join('')}
                  </div>
                  <p className="mt-3 text-sm font-medium text-white">{user?.name || 'You'}</p>
                  <p className="mt-1 text-xs text-white/50">Camera preview is off</p>
                </div>
              )}
            </div>

            {mediaError && (
              <div className="rounded-lg border border-warning-200 bg-warning-50 px-3 py-2 text-sm text-warning-800">
                {mediaError}
              </div>
            )}

            <div className="flex flex-wrap items-center gap-2">
              <Button
                variant="outline"
                size="sm"
                onClick={() => prepareMedia({ audio: micOn, video: camOn })}
                isLoading={mediaBusy}
                leftIcon={<Video size={15} />}
              >
                {localStream ? 'Refresh preview' : 'Enable camera & mic'}
              </Button>
              <Button
                variant={micOn ? 'ghost' : 'warning'}
                size="sm"
                onClick={togglePreviewMic}
                disabled={!streamRef.current}
                leftIcon={micOn ? <Mic size={15} /> : <MicOff size={15} />}
              >
                {micOn ? 'Microphone on' : 'Microphone off'}
              </Button>
              <Button
                variant={camOn ? 'ghost' : 'warning'}
                size="sm"
                onClick={togglePreviewCamera}
                disabled={!streamRef.current}
                leftIcon={camOn ? <Video size={15} /> : <VideoOff size={15} />}
              >
                {camOn ? 'Camera on' : 'Camera off'}
              </Button>
            </div>

            <p className="text-xs text-gray-500">
              Media connects directly between browsers using WebRTC. Nothing is recorded by this
              application.
            </p>
          </CardBody>
        </Card>

        <Card>
          <CardHeader>
            <h2 className="text-lg font-semibold text-gray-900">Room details</h2>
          </CardHeader>
          <CardBody className="space-y-4">
            <div className="flex items-center justify-between gap-3 rounded-lg bg-gray-50 p-3">
              <div>
                <p className="text-[11px] uppercase tracking-wide text-gray-500">Room status</p>
                <p className="mt-1 text-sm font-medium text-gray-900">
                  {room ? (room.status === 'active' ? 'Open' : 'Ended') : 'Not started'}
                </p>
              </div>
              <Video size={18} className={room?.status === 'active' ? 'text-success-600' : 'text-gray-400'} />
            </div>

            <div className="space-y-2 text-sm text-gray-600">
              <p className="flex items-center gap-2">
                <Calendar size={15} className="text-gray-400" />
                {formatViewerDateTime(meeting.startsAt)}
              </p>
              <p className="flex items-center gap-2">
                <Clock size={15} className="text-gray-400" />
                {formatViewerTimeRange(meeting.startsAt, meeting.endsAt)}
              </p>
              <p className="flex items-center gap-2">
                <Users size={15} className="text-gray-400" />
                {room?.participants?.length || 0} in the room now
              </p>
              {meeting.organizer && (
                <div className="flex items-center gap-2 pt-1">
                  <Avatar src={meeting.organizer.avatarUrl} alt={meeting.organizer.name} size="sm" />
                  <span>
                    Host: <span className="font-medium text-gray-900">{meeting.organizer.name}</span>
                  </span>
                </div>
              )}
            </div>

            {roomInfo?.message && (
              <div className="rounded-lg border border-primary-100 bg-primary-50 px-3 py-2 text-sm text-primary-800">
                {roomInfo.message}
              </div>
            )}

            {!viewerAccepted && (
              <div className="rounded-lg border border-warning-200 bg-warning-50 px-3 py-2 text-sm text-warning-800">
                Your invitation is {invitationStatusLabel(meeting.viewerInvitation?.status)}. Accept
                the invitation from the meeting details before joining.
              </div>
            )}

            {meeting.status !== 'scheduled' && (
              <div className="rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-600">
                This meeting is {meeting.statusLabel || meeting.status}. Video rooms are only
                available while the meeting is scheduled.
              </div>
            )}

            {meeting.meetingType !== 'virtual' && (
              <div className="rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-sm text-gray-600">
                This is an {meeting.meetingTypeLabel || meeting.meetingType} meeting, so a video
                room is not available.
              </div>
            )}

            <div className="rounded-lg border border-gray-200 bg-gray-50 p-3 text-xs text-gray-600">
              <p className="flex items-center gap-1.5 font-medium text-gray-800">
                <ShieldCheck size={14} className="text-success-600" />
                Participant-only access
              </p>
              <p className="mt-1">
                The room requires an accepted invitation and a short-lived access token. Knowing
                the meeting or room ID is not enough to enter.
              </p>
            </div>

            <div className="space-y-2">
              {roomEnded ? (
                <Button fullWidth disabled>
                  This room has ended
                </Button>
              ) : !room ? (
                <>
                  <Button
                    fullWidth
                    onClick={() => joinRoom({ withMedia: true })}
                    isLoading={isJoining}
                    disabled={!canStartNow}
                    leftIcon={<Video size={16} />}
                  >
                    {canStartNow ? 'Start & join meeting' : 'Waiting for the host'}
                  </Button>
                  {canStartNow && (
                    <Button
                      fullWidth
                      variant="outline"
                      onClick={() => joinRoom({ withMedia: false })}
                      isLoading={isJoining}
                    >
                      Start without camera &amp; mic
                    </Button>
                  )}
                </>
              ) : (
                <>
                  <Button
                    fullWidth
                    onClick={() => joinRoom({ withMedia: true })}
                    isLoading={isJoining}
                    disabled={!canJoinNow}
                    leftIcon={<Video size={16} />}
                  >
                    Join with camera & mic
                  </Button>
                  <Button
                    fullWidth
                    variant="outline"
                    onClick={() => joinRoom({ withMedia: false })}
                    isLoading={isJoining}
                    disabled={!canJoinNow}
                  >
                    Join without media
                  </Button>
                </>
              )}

              {!withinWindow && !roomEnded && (
                <p className="text-center text-xs text-gray-500">
                  Joining opens {roomInfo?.joinOpensAt
                    ? new Date(roomInfo.joinOpensAt).toLocaleString()
                    : 'shortly before the meeting'}.
                </p>
              )}
            </div>
          </CardBody>
        </Card>
      </div>

      {room?.participants?.length > 0 && (
        <Card>
          <CardHeader>
            <h2 className="text-lg font-semibold text-gray-900">Currently in the room</h2>
          </CardHeader>
          <CardBody>
            <div className="flex flex-wrap gap-3">
              {room.participants.map((participant) => (
                <div
                  key={participant.sessionId || participant.user?.id}
                  className="flex items-center gap-2 rounded-full border border-gray-200 px-3 py-1.5"
                >
                  <Avatar
                    src={participant.user?.avatarUrl}
                    alt={participant.user?.name || 'Participant'}
                    size="sm"
                  />
                  <span className="text-sm text-gray-700">
                    {participant.user?.name || 'Participant'}
                  </span>
                </div>
              ))}
            </div>
          </CardBody>
        </Card>
      )}
    </div>
  );
};
