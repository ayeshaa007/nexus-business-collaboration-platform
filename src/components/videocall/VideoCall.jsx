import React, { useCallback, useEffect, useRef, useState } from 'react';
import {
  AlertCircle,
  Crown,
  Loader2,
  Maximize2,
  Mic,
  MicOff,
  Minimize2,
  Monitor,
  MonitorOff,
  PhoneOff,
  Users,
  Video,
  VideoOff,
  Wifi,
  WifiOff,
} from 'lucide-react';
import { meetingRoomsApi } from '../../api/meetings';
import { normalizeMeetingRoomParticipant, normalizeMeetingSignal } from '../../utils/apiModels';
import { computeRetryDelayMs } from '../../utils/rateLimit';
import {
  connectionLabel,
  formatCallDuration,
  meetingRoomErrorMessage,
  participantInitials,
  shouldInitiateConnection,
} from '../../utils/videoCall';

const SIGNAL_POLL_INTERVAL_MS = 1000;
const HEARTBEAT_INTERVAL_MS = 4000;

const IconButton = ({ onClick, active, danger, disabled, title, children, label }) => (
  <button
    type="button"
    onClick={onClick}
    title={title}
    disabled={disabled}
    className="group flex flex-col items-center gap-1 disabled:cursor-not-allowed disabled:opacity-40"
  >
    <span
      className={`flex h-12 w-12 items-center justify-center rounded-full transition-all ${
        danger
          ? 'bg-red-500 text-white hover:bg-red-600'
          : active
            ? 'bg-gray-600 text-white hover:bg-gray-500'
            : 'bg-white/20 text-white hover:bg-white/30'
      }`}
    >
      {children}
    </span>
    <span className="text-xs text-white/70 group-hover:text-white">{label}</span>
  </button>
);

const RemoteVideo = ({ stream, muted, register }) => {
  const videoRef = useRef(null);

  useEffect(() => {
    if (!videoRef.current) return undefined;

    videoRef.current.srcObject = stream || null;

    if (stream) {
      const play = () => videoRef.current?.play().catch(() => {});
      play();
    }

    return () => {
      if (videoRef.current) videoRef.current.srcObject = null;
    };
  }, [stream]);

  return (
    <video
      ref={(element) => {
        videoRef.current = element;
        register?.(element);
      }}
      autoPlay
      playsInline
      muted={muted}
      className="h-full w-full object-cover"
    />
  );
};

const ParticipantTile = ({
  participant,
  isLocal,
  localStream,
  screenStream,
  micOn,
  camOn,
  shootingScreen,
  registerVideo,
  audioEnabled,
}) => {
  const isScreen = isLocal ? shootingScreen : participant.sharing;
  const stream = isLocal ? (isScreen ? screenStream : localStream) : participant.stream;
  const cameraOn = isLocal ? camOn || isScreen : participant.camOn || isScreen;
  const micEnabled = isLocal ? micOn : participant.micOn;
  const connectionState = isLocal ? 'connected' : participant.connectionState;
  const name = isLocal ? 'You' : participant.user?.name || 'Participant';
  const avatarUrl = isLocal ? null : participant.user?.avatarUrl;

  return (
    <div className="relative flex min-h-[180px] flex-col overflow-hidden rounded-2xl bg-gray-800 ring-1 ring-white/10">
      <div className={`relative flex-1 ${isLocal && camOn && !isScreen ? 'scale-x-[-1]' : ''}`}>
        {stream && cameraOn ? (
          <RemoteVideo
            stream={stream}
            muted={isLocal || !audioEnabled}
            register={(element) => registerVideo?.(isLocal ? null : participant.user?.id, element)}
          />
        ) : (
          <div className="flex h-full min-h-[180px] items-center justify-center bg-gradient-to-br from-gray-800 to-gray-900">
            {avatarUrl ? (
              <img
                src={avatarUrl}
                alt={name}
                className="h-20 w-20 rounded-full object-cover ring-2 ring-white/20"
              />
            ) : (
              <div className="flex h-20 w-20 items-center justify-center rounded-full bg-primary-600 text-2xl font-bold text-white ring-2 ring-white/20">
                {participantInitials(name)}
              </div>
            )}
          </div>
        )}

        <div className="absolute left-3 top-3 flex items-center gap-2 rounded-full bg-black/45 px-2.5 py-1 text-xs text-white">
          {isLocal && participant.isOrganizer && <Crown size={12} className="text-amber-300" />}
          <span className="max-w-[150px] truncate font-medium">{name}</span>
          {isScreen && (
            <span className="rounded-full bg-emerald-500/80 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide">
              Screen
            </span>
          )}
        </div>

        <div className="absolute bottom-3 left-3 flex items-center gap-2">
          <span className="flex h-7 w-7 items-center justify-center rounded-full bg-black/45 text-white">
            {micEnabled ? <Mic size={13} /> : <MicOff size={13} className="text-red-300" />}
          </span>
          <span className="flex h-7 w-7 items-center justify-center rounded-full bg-black/45 text-white">
            {cameraOn ? <Video size={13} /> : <VideoOff size={13} className="text-red-300" />}
          </span>
          {!isLocal && (
            <span
              className={`rounded-full px-2 py-0.5 text-[10px] font-medium ${
                connectionState === 'connected'
                  ? 'bg-emerald-500/20 text-emerald-200'
                  : 'bg-amber-500/20 text-amber-200'
              }`}
            >
              {connectionLabel(connectionState)}
            </span>
          )}
        </div>
      </div>
    </div>
  );
};

export const VideoCall = ({
  meeting,
  room,
  session,
  participants: initialParticipants = [],
  iceServers = [],
  initialCursor = 0,
  localStream,
  viewer,
  isOrganizer,
  onLeave,
  onEnd,
  onRoomEnded,
  onEnableMedia,
}) => {
  const [micOn, setMicOn] = useState(() => Boolean(localStream?.getAudioTracks().length));
  const [camOn, setCamOn] = useState(() => Boolean(localStream?.getVideoTracks().length));
  const [screenStream, setScreenStream] = useState(null);
  const [sharingScreen, setSharingScreen] = useState(false);
  const [peers, setPeers] = useState({});
  const [callDuration, setCallDuration] = useState(() => {
    const joined = session?.joinedAt ? new Date(session.joinedAt).getTime() : Date.now();
    return Number.isNaN(joined) ? 0 : Math.max(0, Math.floor((Date.now() - joined) / 1000));
  });
  const [connectionState, setConnectionState] = useState('connecting');
  const [error, setError] = useState('');
  const [syncNotice, setSyncNotice] = useState('');
  const [participantsOpen, setParticipantsOpen] = useState(false);
  const [fullscreen, setFullscreen] = useState(false);
  const [confirmAction, setConfirmAction] = useState(null);
  const [isBusy, setIsBusy] = useState(false);
  const [roomEnded, setRoomEnded] = useState(false);
  const [audioEnabled, setAudioEnabled] = useState(false);
  const [mediaBusy, setMediaBusy] = useState(false);

  const localStreamRef = useRef(localStream);
  const peersRef = useRef(new Map());
  const participantsRef = useRef(new Map());
  const mediaStatesRef = useRef(new Map());
  const cursorRef = useRef(initialCursor);
  const stoppedRef = useRef(false);
  const signalTimerRef = useRef(null);
  const heartbeatTimerRef = useRef(null);
  const signalBackoffRef = useRef(0);
  const heartbeatBackoffRef = useRef(0);
  const durationTimerRef = useRef(null);
  const remoteVideosRef = useRef(new Map());
  const screenStreamRef = useRef(null);
  const sharingRef = useRef(false);

  const myUserId = viewer?.id;

  const registerRemoteVideo = useCallback((userId, element) => {
    if (!userId) return;

    if (element) {
      remoteVideosRef.current.set(userId, element);
    } else {
      remoteVideosRef.current.delete(userId);
    }
  }, []);

  const notifyEnded = useCallback(
    (message) => {
      if (stoppedRef.current) return;

      stoppedRef.current = true;
      setRoomEnded(true);
      setConnectionState('disconnected');
      setError(message || 'The meeting room has ended.');
      if (signalTimerRef.current) clearTimeout(signalTimerRef.current);
      if (heartbeatTimerRef.current) clearTimeout(heartbeatTimerRef.current);
      if (durationTimerRef.current) clearInterval(durationTimerRef.current);

      peersRef.current.forEach((peer) => {
        try {
          peer.pc.close();
        } catch {
          // Already closed.
        }
      });
      peersRef.current.clear();
      setPeers({});
      onRoomEnded?.(message || 'The meeting room has ended.');
    },
    [onRoomEnded],
  );

  const sendSignal = useCallback(
    async (type, targetId, payload) => {
      if (stoppedRef.current) return;

      try {
        await meetingRoomsApi.sendSignal(room.id, session.token, {
          type,
          targetId: targetId || undefined,
          payload,
        });
      } catch (signalError) {
        if ([401, 403, 409].includes(signalError.status)) {
          notifyEnded(meetingRoomErrorMessage(signalError));
          return;
        }

        setError('Unable to deliver a signaling message. Retrying automatically.');
      }
    },
    [meeting, notifyEnded, room.id, session.token],
  );

  const updatePeerState = useCallback((userId, changes) => {
    setPeers((previous) => {
      const current = previous[userId];

      if (!current) return previous;

      return {
        ...previous,
        [userId]: { ...current, ...changes },
      };
    });
  }, []);

  const desiredVideoTrack = useCallback(() => {
    if (sharingRef.current && screenStreamRef.current) {
      return screenStreamRef.current.getVideoTracks()[0] || null;
    }

    return localStreamRef.current?.getVideoTracks()[0] || null;
  }, []);

  const replaceVideoTrack = useCallback(
    async (track) => {
      const replacements = [];

      peersRef.current.forEach((peer) => {
        if (peer.videoSender) {
          replacements.push(peer.videoSender.replaceTrack(track || null).catch(() => {}));
        }
      });

      await Promise.allSettled(replacements);
    },
    [],
  );

  const flushCandidates = useCallback(async (peer) => {
    const candidates = peer.pendingCandidates.splice(0);

    for (const candidate of candidates) {
      try {
        await peer.pc.addIceCandidate(candidate);
      } catch {
        // A stale candidate can arrive after a renegotiation.
      }
    }
  }, []);

  const closePeer = useCallback((userId) => {
    const peer = peersRef.current.get(userId);

    if (!peer) return;

    try {
      peer.pc.close();
    } catch {
      // Already closed.
    }

    peersRef.current.delete(userId);
    mediaStatesRef.current.delete(userId);
    remoteVideosRef.current.delete(userId);

    setPeers((previous) => {
      const next = { ...previous };
      delete next[userId];
      return next;
    });
  }, []);

  const createOffer = useCallback(
    async (peer) => {
      peer.makingOffer = true;

      try {
        const offer = await peer.pc.createOffer();
        await peer.pc.setLocalDescription(offer);
        await sendSignal('offer', peer.user.id, {
          sdp: peer.pc.localDescription.sdp,
          type: peer.pc.localDescription.type,
        });
      } catch (offerError) {
        setError('Unable to negotiate a peer connection. Waiting to retry.');
        updatePeerState(peer.user.id, { connectionState: 'failed' });
      } finally {
        peer.makingOffer = false;
      }
    },
    [sendSignal, updatePeerState],
  );

  const ensurePeer = useCallback(
    (user, joinedAt, initiate, sessionId = null) => {
      if (!user?.id || user.id === myUserId) return null;

      const existing = peersRef.current.get(user.id);

      if (existing) {
        if (sessionId && existing.sessionId && sessionId !== existing.sessionId) {
          closePeer(user.id);
        } else {
          if (initiate && !existing.initiated && existing.pc.signalingState === 'stable') {
            existing.initiated = true;
            createOffer(existing);
          }
          return existing;
        }
      }

      const pc = new RTCPeerConnection({ iceServers });
      const remoteStream = new MediaStream();
      const mediaState = mediaStatesRef.current.get(user.id) || {};
      const peer = {
        pc,
        user,
        joinedAt,
        sessionId,
        remoteStream,
        pendingCandidates: [],
        makingOffer: false,
        initiated: initiate,
        videoSender: null,
        audioSender: null,
        connectionState: 'connecting',
        micOn: mediaState.micOn ?? true,
        camOn: mediaState.camOn ?? true,
        sharing: mediaState.sharing ?? false,
      };

      const audioTrack = localStreamRef.current?.getAudioTracks()[0] || null;
      const videoTrack = desiredVideoTrack();
      const audioTransceiver = pc.addTransceiver('audio', { direction: 'sendrecv' });
      const videoTransceiver = pc.addTransceiver('video', { direction: 'sendrecv' });

      peer.audioSender = audioTransceiver.sender;
      peer.videoSender = videoTransceiver.sender;

      if (audioTrack) peer.audioSender.replaceTrack(audioTrack).catch(() => {});
      if (videoTrack) peer.videoSender.replaceTrack(videoTrack).catch(() => {});

      pc.onicecandidate = (event) => {
        if (event.candidate) {
          sendSignal('ice', user.id, { candidate: event.candidate.toJSON() });
        }
      };

      pc.ontrack = (event) => {
        const incoming = event.streams?.[0]?.getTracks?.() || [event.track];

        incoming.filter(Boolean).forEach((track) => {
          if (!remoteStream.getTracks().some((existingTrack) => existingTrack.id === track.id)) {
            remoteStream.addTrack(track);
          }
        });

        updatePeerState(user.id, { stream: remoteStream });
      };

      pc.onconnectionstatechange = () => {
        const state = pc.connectionState === 'new' ? 'connecting' : pc.connectionState;
        updatePeerState(user.id, { connectionState: state });

        if (state === 'failed' && peer.initiated) {
          window.setTimeout(() => {
            if (!stoppedRef.current && peersRef.current.get(user.id)?.pc === pc) {
              createOffer({ ...peer, pc });
            }
          }, 3000);
        }
      };

      peersRef.current.set(user.id, peer);

      setPeers((previous) => ({
        ...previous,
        [user.id]: {
          user,
          joinedAt,
          stream: remoteStream,
          connectionState: 'connecting',
          micOn: peer.micOn,
          camOn: peer.camOn,
          sharing: peer.sharing,
        },
      }));

      if (initiate) {
        createOffer(peer);
      }

      return peer;
    },
    [createOffer, desiredVideoTrack, iceServers, myUserId, sendSignal, updatePeerState],
  );

  const handleSignal = useCallback(
    async (signal) => {
      const senderId = signal.senderId;

      if (!senderId || senderId === myUserId) return;

      if (signal.type === 'room_ended') {
        notifyEnded(signal.payload?.reason === 'meeting_cancelled'
          ? 'The organizer cancelled the meeting.'
          : 'The organizer ended the meeting.');
        return;
      }

      if (signal.type === 'peer_left') {
        closePeer(senderId);
        return;
      }

      if (signal.type === 'media_state') {
        mediaStatesRef.current.set(senderId, {
          ...(mediaStatesRef.current.get(senderId) || {}),
          micOn: Boolean(signal.payload?.micOn),
          camOn: Boolean(signal.payload?.camOn),
        });
        updatePeerState(senderId, {
          micOn: Boolean(signal.payload?.micOn),
          camOn: Boolean(signal.payload?.camOn),
        });
        return;
      }

      if (signal.type === 'screen_state') {
        mediaStatesRef.current.set(senderId, {
          ...(mediaStatesRef.current.get(senderId) || {}),
          sharing: Boolean(signal.payload?.sharing),
        });
        updatePeerState(senderId, { sharing: Boolean(signal.payload?.sharing) });
        return;
      }

      const known = participantsRef.current.get(senderId);
      const user = known?.user || { id: senderId, name: 'Participant', avatarUrl: null };
      const peer = ensurePeer(user, known?.joinedAt, false, known?.sessionId);

      if (!peer) return;

      try {
        if (signal.type === 'offer') {
          if (peer.pc.signalingState === 'have-local-offer') {
            // Both ends offered at the same time (usually after a reconnect).
            // Roll back and accept the remote offer instead of deadlocking.
            try {
              await peer.pc.setLocalDescription({ type: 'rollback' });
            } catch {
              // Peer connections without rollback support fall through.
            }
          }

          if (peer.makingOffer || peer.pc.signalingState !== 'stable') {
            return;
          }

          await peer.pc.setRemoteDescription({
            type: 'offer',
            sdp: signal.payload?.sdp,
          });
          await flushCandidates(peer);
          const answer = await peer.pc.createAnswer();
          await peer.pc.setLocalDescription(answer);
          await sendSignal('answer', senderId, {
            sdp: peer.pc.localDescription.sdp,
            type: peer.pc.localDescription.type,
          });
          return;
        }

        if (signal.type === 'answer') {
          if (peer.pc.signalingState === 'have-local-offer') {
            await peer.pc.setRemoteDescription({
              type: 'answer',
              sdp: signal.payload?.sdp,
            });
            await flushCandidates(peer);
          }
          return;
        }

        if (signal.type === 'ice' && signal.payload?.candidate) {
          const candidate = signal.payload.candidate;

          if (peer.pc.remoteDescription) {
            await peer.pc.addIceCandidate(candidate);
          } else {
            peer.pendingCandidates.push(candidate);
          }
        }
      } catch (signalError) {
        setError('A peer connection message failed. Reconnection will be attempted.');
      }
    },
    [
      closePeer,
      ensurePeer,
      flushCandidates,
      myUserId,
      notifyEnded,
      sendSignal,
      updatePeerState,
    ],
  );

  const applyPresence = useCallback(
    (rawParticipants) => {
      if (stoppedRef.current) return;

      const participants = (rawParticipants || [])
        .map(normalizeMeetingRoomParticipant)
        .filter((participant) => participant?.user?.id && participant.user.id !== myUserId);

      const seen = new Set();

      participants.forEach((participant) => {
        const userId = participant.user.id;
        seen.add(userId);
        participantsRef.current.set(userId, participant);

        const existing = peersRef.current.get(userId);

        if (!existing) {
          ensurePeer(
            participant.user,
            participant.joinedAt,
            shouldInitiateConnection(myUserId, participant),
            participant.sessionId,
          );
        } else if (
          participant.sessionId &&
          existing.sessionId &&
          participant.sessionId !== existing.sessionId
        ) {
          closePeer(userId);
          ensurePeer(
            participant.user,
            participant.joinedAt,
            shouldInitiateConnection(myUserId, participant),
            participant.sessionId,
          );
        } else {
          updatePeerState(userId, { user: participant.user, joinedAt: participant.joinedAt });
        }
      });

      peersRef.current.forEach((peer, userId) => {
        if (!seen.has(userId)) {
          closePeer(userId);
        }
      });

      setPeers((previous) => {
        const next = { ...previous };

        participants.forEach((participant) => {
          const userId = participant.user.id;
          next[userId] = {
            ...(next[userId] || {}),
            user: participant.user,
            joinedAt: participant.joinedAt,
            connectionState: next[userId]?.connectionState || 'connecting',
            stream: next[userId]?.stream || peersRef.current.get(userId)?.remoteStream || null,
            micOn: next[userId]?.micOn ?? true,
            camOn: next[userId]?.camOn ?? true,
            sharing: next[userId]?.sharing ?? false,
          };
        });

        return next;
      });
    },
    [
      closePeer,
      ensurePeer,
      myUserId,
      updatePeerState,
    ],
  );

  useEffect(() => {
    localStreamRef.current = localStream;

    if (!localStream) return;

    const audioTrack = localStream.getAudioTracks()[0] || null;
    const videoTrack = localStream.getVideoTracks()[0] || null;

    peersRef.current.forEach((peer) => {
      if (peer.audioSender) {
        peer.audioSender.replaceTrack(audioTrack).catch(() => {});
      }

      if (peer.videoSender && !sharingRef.current) {
        peer.videoSender.replaceTrack(videoTrack).catch(() => {});
      }
    });
  }, [localStream]);

  useEffect(() => {
    stoppedRef.current = false;

    const pollSignals = async () => {
      if (stoppedRef.current) return;

      let nextDelay = SIGNAL_POLL_INTERVAL_MS;

      try {
        const response = await meetingRoomsApi.signals(
          room.id,
          session.token,
          cursorRef.current,
        );
        const signals = (response?.signals || [])
          .map(normalizeMeetingSignal)
          .filter(Boolean);

        cursorRef.current = response?.cursor ?? cursorRef.current;
        setConnectionState('connected');
        setError('');
        signalBackoffRef.current = 0;
        setSyncNotice('');

        for (const signal of signals) {
          if (stoppedRef.current) break;
          await handleSignal(signal);
        }
      } catch (pollError) {
        if ([401, 403, 409].includes(pollError.status)) {
          notifyEnded(meetingRoomErrorMessage(pollError));
          return;
        }

        setConnectionState('reconnecting');

        if (pollError.status === 429) {
          // Honour the server's Retry-After value, then back off further if
          // throttling persists instead of silently retrying every second.
          signalBackoffRef.current += 1;
          nextDelay =
            computeRetryDelayMs(pollError, signalBackoffRef.current) ??
            SIGNAL_POLL_INTERVAL_MS;
          setSyncNotice('Live call updates are temporarily rate-limited. Retrying automatically…');
        } else {
          signalBackoffRef.current = 0;
        }
      } finally {
        if (!stoppedRef.current) {
          signalTimerRef.current = window.setTimeout(pollSignals, nextDelay);
        }
      }
    };

    const heartbeat = async () => {
      if (stoppedRef.current) return;

      let nextDelay = HEARTBEAT_INTERVAL_MS;

      try {
        const response = await meetingRoomsApi.heartbeat(room.id, session.token);

        if (response?.room?.status === 'ended') {
          notifyEnded('The meeting room has ended.');
          return;
        }

        applyPresence(response?.participants || []);
        setConnectionState('connected');
        heartbeatBackoffRef.current = 0;
      } catch (heartbeatError) {
        if ([401, 403, 409].includes(heartbeatError.status)) {
          notifyEnded(meetingRoomErrorMessage(heartbeatError));
          return;
        }

        setConnectionState('reconnecting');

        if (heartbeatError.status === 429) {
          heartbeatBackoffRef.current += 1;
          nextDelay =
            computeRetryDelayMs(heartbeatError, heartbeatBackoffRef.current) ??
            HEARTBEAT_INTERVAL_MS;
          setSyncNotice('Presence updates are temporarily rate-limited. Retrying automatically…');
        } else {
          heartbeatBackoffRef.current = 0;
        }
      } finally {
        if (!stoppedRef.current) {
          heartbeatTimerRef.current = window.setTimeout(heartbeat, nextDelay);
        }
      }
    };

    applyPresence(initialParticipants);
    pollSignals();
    heartbeat();
    sendSignal('media_state', null, { micOn, camOn });

    durationTimerRef.current = window.setInterval(() => {
      setCallDuration((previous) => previous + 1);
    }, 1000);

    return () => {
      stoppedRef.current = true;

      if (signalTimerRef.current) clearTimeout(signalTimerRef.current);
      if (heartbeatTimerRef.current) clearTimeout(heartbeatTimerRef.current);
      if (durationTimerRef.current) clearInterval(durationTimerRef.current);

      peersRef.current.forEach((peer) => {
        try {
          peer.pc.close();
        } catch {
          // Already closed.
        }
      });
      peersRef.current.clear();
    };
    // The room and session are immutable for the lifetime of this call view.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [room.id, session.token]);

  useEffect(() => {
    const audioTracks = localStream?.getAudioTracks() || [];
    const videoTracks = localStream?.getVideoTracks() || [];

    setMicOn(audioTracks.some((track) => track.enabled));
    setCamOn(videoTracks.some((track) => track.enabled));

    const handleEnded = () => {
      setMicOn(localStream?.getAudioTracks().some((track) => track.enabled) || false);
      setCamOn(localStream?.getVideoTracks().some((track) => track.enabled) || false);
      sendSignal('media_state', null, {
        micOn: localStream?.getAudioTracks().some((track) => track.enabled) || false,
        camOn: localStream?.getVideoTracks().some((track) => track.enabled) || false,
      });
    };

    [...audioTracks, ...videoTracks].forEach((track) => {
      track.addEventListener('ended', handleEnded);
    });

    return () => {
      [...audioTracks, ...videoTracks].forEach((track) => {
        track.removeEventListener('ended', handleEnded);
      });
    };
  }, [localStream, sendSignal]);

  const toggleMic = () => {
    const tracks = localStreamRef.current?.getAudioTracks() || [];

    if (tracks.length === 0) {
      setError('No microphone is available. You can still listen to the meeting.');
      return;
    }

    const next = !micOn;
    tracks.forEach((track) => {
      track.enabled = next;
    });
    setMicOn(next);
    sendSignal('media_state', null, { micOn: next, camOn });
  };

  const toggleCamera = () => {
    const tracks = localStreamRef.current?.getVideoTracks() || [];

    if (tracks.length === 0) {
      setError('No camera is available. You can still listen to the meeting.');
      return;
    }

    const next = !camOn;
    tracks.forEach((track) => {
      track.enabled = next;
    });
    setCamOn(next);
    sendSignal('media_state', null, { micOn, camOn: next });
  };

  const stopScreenShare = async () => {
    screenStreamRef.current?.getTracks().forEach((track) => track.stop());
    screenStreamRef.current = null;
    setScreenStream(null);
    sharingRef.current = false;
    setSharingScreen(false);
    await replaceVideoTrack(localStreamRef.current?.getVideoTracks()[0] || null);
    sendSignal('screen_state', null, { sharing: false });
  };

  const toggleScreenShare = async () => {
    if (sharingScreen) {
      await stopScreenShare();
      return;
    }

    if (!navigator.mediaDevices?.getDisplayMedia) {
      setError('Screen sharing is not supported by this browser.');
      return;
    }

    try {
      const stream = await navigator.mediaDevices.getDisplayMedia({
        video: true,
        audio: false,
      });
      const [track] = stream.getVideoTracks();

      if (!track) {
        stream.getTracks().forEach((item) => item.stop());
        return;
      }

      screenStreamRef.current = stream;
      setScreenStream(stream);
      sharingRef.current = true;
      setSharingScreen(true);
      await replaceVideoTrack(track);
      sendSignal('screen_state', null, { sharing: true });

      track.addEventListener('ended', () => {
        stopScreenShare();
      });
    } catch (screenError) {
      if (screenError?.name !== 'NotAllowedError') {
        setError('Unable to start screen sharing.');
      }
    }
  };

  const enableAudio = () => {
    setAudioEnabled(true);
    remoteVideosRef.current.forEach((video) => {
      if (video) {
        video.muted = false;
        video.play().catch(() => {});
      }
    });
  };

  const enableMedia = async () => {
    if (!onEnableMedia || mediaBusy) return;

    setMediaBusy(true);

    try {
      await onEnableMedia();
    } finally {
      setMediaBusy(false);
    }
  };

  const leaveRoom = async () => {
    setIsBusy(true);
    setConfirmAction(null);

    try {
      await meetingRoomsApi.leave(room.id, session.token);
    } catch {
      // Leaving is best effort; local cleanup still proceeds.
    } finally {
      stoppedRef.current = true;
      screenStreamRef.current?.getTracks().forEach((track) => track.stop());
      peersRef.current.forEach((peer) => {
        try {
          peer.pc.close();
        } catch {
          // Already closed.
        }
      });
      peersRef.current.clear();
      setIsBusy(false);
      onLeave?.();
    }
  };

  const endMeeting = async () => {
    setIsBusy(true);
    setConfirmAction(null);

    try {
      await meetingRoomsApi.end(room.id, session.token);
      stoppedRef.current = true;
      screenStreamRef.current?.getTracks().forEach((track) => track.stop());
      peersRef.current.forEach((peer) => {
        try {
          peer.pc.close();
        } catch {
          // Already closed.
        }
      });
      peersRef.current.clear();
      onEnd?.();
    } catch (endError) {
      setError(meetingRoomErrorMessage(endError));
      setIsBusy(false);
    }
  };

  const remotePeers = Object.entries(peers);
  const participantCount = remotePeers.length + 1;
  const canShareScreen = Boolean(navigator.mediaDevices?.getDisplayMedia);

  return (
    <div
      className={`relative flex flex-col overflow-hidden rounded-2xl bg-gray-900 ${
        fullscreen ? 'fixed inset-0 z-50 rounded-none' : 'min-h-[600px]'
      }`}
    >
      <div className="flex flex-wrap items-center justify-between gap-3 border-b border-gray-800 px-5 py-3">
        <div className="min-w-0">
          <p className="truncate text-sm font-semibold text-white">
            {meeting?.title || 'Video meeting'}
          </p>
          <p className="mt-0.5 text-xs text-white/50">
            {room?.startedAt
              ? `Started ${new Date(room.startedAt).toLocaleTimeString([], {
                  hour: 'numeric',
                  minute: '2-digit',
                })}`
              : 'Live room'}
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <span className="flex items-center gap-1.5 rounded-full bg-black/40 px-3 py-1.5 text-xs text-white">
            <span className="h-2 w-2 rounded-full bg-red-500" />
            {formatCallDuration(callDuration)}
          </span>
          <span
            className={`flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs ${
              connectionState === 'connected'
                ? 'bg-emerald-500/20 text-emerald-200'
                : 'bg-amber-500/20 text-amber-200'
            }`}
          >
            {connectionState === 'connected' ? <Wifi size={12} /> : <WifiOff size={12} />}
            {connectionLabel(connectionState)}
          </span>
          <button
            type="button"
            onClick={() => setFullscreen((previous) => !previous)}
            className="flex h-8 w-8 items-center justify-center rounded-full bg-black/40 text-white hover:bg-black/60"
            title={fullscreen ? 'Exit fullscreen' : 'Fullscreen'}
          >
            {fullscreen ? <Minimize2 size={14} /> : <Maximize2 size={14} />}
          </button>
        </div>
      </div>

      {!audioEnabled && remotePeers.length > 0 && (
        <div className="flex items-center justify-between gap-3 border-b border-amber-500/30 bg-amber-500/10 px-5 py-2 text-xs text-amber-100">
          <span>Browser audio is muted until you interact with the page.</span>
          <button
            type="button"
            onClick={enableAudio}
            className="rounded-full bg-amber-400 px-3 py-1 font-semibold text-gray-900 hover:bg-amber-300"
          >
            Enable audio
          </button>
        </div>
      )}

      {!localStream && onEnableMedia && (
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-primary-500/30 bg-primary-500/10 px-5 py-2 text-xs text-primary-100">
          <span>You joined without camera and microphone.</span>
          <button
            type="button"
            onClick={enableMedia}
            disabled={mediaBusy}
            className="rounded-full bg-primary-500 px-3 py-1 font-semibold text-white hover:bg-primary-400 disabled:opacity-60"
          >
            {mediaBusy ? 'Starting…' : 'Enable camera & mic'}
          </button>
        </div>
      )}

      {syncNotice && (
        <div className="flex items-start gap-2 border-b border-amber-500/30 bg-amber-500/10 px-5 py-2 text-xs text-amber-100">
          <AlertCircle size={14} className="mt-0.5 flex-shrink-0" />
          <span>{syncNotice}</span>
        </div>
      )}

      {error && (
        <div className="flex items-start gap-2 border-b border-red-500/30 bg-red-500/10 px-5 py-2 text-xs text-red-100">
          <AlertCircle size={14} className="mt-0.5 flex-shrink-0" />
          <span>{error}</span>
          <button
            type="button"
            onClick={() => setError('')}
            className="ml-auto text-red-200 hover:text-white"
          >
            Dismiss
          </button>
        </div>
      )}

      <div className="flex min-h-0 flex-1 flex-col">
        <div className="relative flex-1 p-3">
          <div
            className={`grid gap-3 ${
              participantCount <= 1
                ? 'grid-cols-1'
                : participantCount === 2
                  ? 'grid-cols-1 lg:grid-cols-2'
                  : 'grid-cols-1 md:grid-cols-2 xl:grid-cols-3'
            }`}
          >
            <ParticipantTile
              participant={{ isOrganizer, user: viewer }}
              isLocal
              localStream={localStream}
              screenStream={screenStream}
              micOn={micOn}
              camOn={camOn}
              shootingScreen={sharingScreen}
              registerVideo={registerRemoteVideo}
              audioEnabled={audioEnabled}
            />

            {remotePeers.map(([userId, peer]) => (
              <ParticipantTile
                key={userId}
                participant={peer}
                isLocal={false}
                localStream={null}
                screenStream={null}
                micOn={micOn}
                camOn={camOn}
                shootingScreen={false}
                registerVideo={registerRemoteVideo}
                audioEnabled={audioEnabled}
              />
            ))}
          </div>

          {remotePeers.length === 0 && !roomEnded && (
            <div className="pointer-events-none absolute inset-x-3 bottom-6 flex justify-center">
              <div className="flex items-center gap-2 rounded-full bg-black/50 px-4 py-2 text-xs text-white/80">
                <Loader2 size={13} className="animate-spin" />
                Waiting for other participants to join…
              </div>
            </div>
          )}
        </div>

        {participantsOpen && (
          <aside className="border-t border-gray-800 bg-gray-900/95 px-4 py-3">
            <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-white/50">
              Participants ({participantCount})
            </p>
            <div className="grid gap-2 sm:grid-cols-2">
              <div className="flex items-center gap-3 rounded-lg bg-white/5 px-3 py-2">
                <span className="flex h-8 w-8 items-center justify-center rounded-full bg-primary-600 text-xs font-bold text-white">
                  {participantInitials(viewer?.name || 'You')}
                </span>
                <span className="flex-1 truncate text-sm text-white">You</span>
                {micOn ? <Mic size={14} className="text-white/60" /> : <MicOff size={14} className="text-red-300" />}
                {camOn ? <Video size={14} className="text-white/60" /> : <VideoOff size={14} className="text-red-300" />}
              </div>
              {remotePeers.map(([userId, peer]) => (
                <div key={userId} className="flex items-center gap-3 rounded-lg bg-white/5 px-3 py-2">
                  <span className="flex h-8 w-8 items-center justify-center rounded-full bg-primary-600 text-xs font-bold text-white">
                    {participantInitials(peer.user?.name)}
                  </span>
                  <span className="flex-1 truncate text-sm text-white">
                    {peer.user?.name || 'Participant'}
                  </span>
                  {peer.micOn ? <Mic size={14} className="text-white/60" /> : <MicOff size={14} className="text-red-300" />}
                  {peer.camOn ? <Video size={14} className="text-white/60" /> : <VideoOff size={14} className="text-red-300" />}
                </div>
              ))}
            </div>
          </aside>
        )}
      </div>

      <div className="flex flex-wrap items-center justify-center gap-5 border-t border-gray-800 bg-gray-900 px-4 py-4">
        <IconButton
          onClick={toggleMic}
          active={!micOn}
          title={micOn ? 'Mute microphone' : 'Unmute microphone'}
          label={micOn ? 'Mute' : 'Unmute'}
        >
          {micOn ? <Mic size={20} /> : <MicOff size={20} />}
        </IconButton>

        <IconButton
          onClick={toggleCamera}
          active={!camOn}
          title={camOn ? 'Turn camera off' : 'Turn camera on'}
          label={camOn ? 'Stop video' : 'Start video'}
        >
          {camOn ? <Video size={20} /> : <VideoOff size={20} />}
        </IconButton>

        <IconButton
          onClick={toggleScreenShare}
          active={sharingScreen}
          disabled={!canShareScreen}
          title={sharingScreen ? 'Stop sharing screen' : 'Share screen'}
          label={sharingScreen ? 'Stop share' : 'Share'}
        >
          {sharingScreen ? <MonitorOff size={20} /> : <Monitor size={20} />}
        </IconButton>

        <IconButton
          onClick={() => setParticipantsOpen((previous) => !previous)}
          active={participantsOpen}
          title="Show participants"
          label="People"
        >
          <Users size={20} />
        </IconButton>

        <IconButton
          danger
          onClick={() => setConfirmAction('leave')}
          title="Leave meeting"
          label="Leave"
        >
          <PhoneOff size={20} />
        </IconButton>

        {isOrganizer && (
          <button
            type="button"
            onClick={() => setConfirmAction('end')}
            className="rounded-full bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700"
          >
            End meeting
          </button>
        )}
      </div>

      {(confirmAction || roomEnded) && (
        <div className="absolute inset-0 z-20 flex items-center justify-center bg-black/70 p-4">
          <div className="w-full max-w-md rounded-2xl bg-white p-5 shadow-2xl">
            {roomEnded ? (
              <>
                <h3 className="text-lg font-semibold text-gray-900">Meeting ended</h3>
                <p className="mt-2 text-sm text-gray-600">{error}</p>
                <button
                  type="button"
                  onClick={onLeave}
                  className="mt-4 w-full rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700"
                >
                  Return to meetings
                </button>
              </>
            ) : (
              <>
                <h3 className="text-lg font-semibold text-gray-900">
                  {confirmAction === 'end' ? 'End meeting for everyone?' : 'Leave this meeting?'}
                </h3>
                <p className="mt-2 text-sm text-gray-600">
                  {confirmAction === 'end'
                    ? 'The room will close for every participant. This cannot be undone.'
                    : 'You can rejoin while the room remains open.'}
                </p>
                <div className="mt-5 flex justify-end gap-2">
                  <button
                    type="button"
                    onClick={() => setConfirmAction(null)}
                    className="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"
                    disabled={isBusy}
                  >
                    Cancel
                  </button>
                  <button
                    type="button"
                    onClick={confirmAction === 'end' ? endMeeting : leaveRoom}
                    className={`rounded-lg px-4 py-2 text-sm font-semibold text-white ${
                      confirmAction === 'end'
                        ? 'bg-red-600 hover:bg-red-700'
                        : 'bg-primary-600 hover:bg-primary-700'
                    }`}
                    disabled={isBusy}
                  >
                    {isBusy ? 'Please wait…' : confirmAction === 'end' ? 'End meeting' : 'Leave'}
                  </button>
                </div>
              </>
            )}
          </div>
        </div>
      )}
    </div>
  );
};
