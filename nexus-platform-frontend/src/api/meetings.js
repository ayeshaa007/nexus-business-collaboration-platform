import { api } from './client';
import buildQuery from './query';

export const meetingsApi = {
  list: (params = {}) => api.getPage(`/meetings${buildQuery(params)}`),
  show: (id) => api.get(`/meetings/${encodeURIComponent(id)}`),
  create: (payload) => api.post('/meetings', payload),
  update: (id, payload) => api.patch(`/meetings/${encodeURIComponent(id)}`, payload),
  cancel: (id, reason) =>
    api.patch(`/meetings/${encodeURIComponent(id)}/cancel`, {
      reason: reason?.trim() || null,
    }),
  complete: (id) => api.patch(`/meetings/${encodeURIComponent(id)}/complete`),
  participants: (id) => api.get(`/meetings/${encodeURIComponent(id)}/participants`),
  addParticipants: (id, participantIds) =>
    api.post(`/meetings/${encodeURIComponent(id)}/participants`, { participantIds }),
  removeParticipant: (id, userId) =>
    api.delete(
      `/meetings/${encodeURIComponent(id)}/participants/${encodeURIComponent(userId)}`,
    ),
  activity: (id, params = {}) =>
    api.getPage(`/meetings/${encodeURIComponent(id)}/activity${buildQuery(params)}`),
  invitations: (params = {}) =>
    api.getPage(`/meeting-invitations${buildQuery(params)}`),
  respond: (id, status) =>
    api.patch(`/meetings/${encodeURIComponent(id)}/invitation`, { status }),
};

const roomToken = (token) => ({
  headers: { 'X-Meeting-Token': token },
});

export const meetingRoomsApi = {
  show: (meetingId) =>
    api.get(`/meetings/${encodeURIComponent(meetingId)}/room`),
  start: (meetingId) =>
    api.post(`/meetings/${encodeURIComponent(meetingId)}/room/start`),
  join: (meetingId) =>
    api.post(`/meetings/${encodeURIComponent(meetingId)}/room/join`),
  heartbeat: (roomId, token) =>
    api.post(
      `/meeting-rooms/${encodeURIComponent(roomId)}/heartbeat`,
      undefined,
      roomToken(token),
    ),
  leave: (roomId, token) =>
    api.post(
      `/meeting-rooms/${encodeURIComponent(roomId)}/leave`,
      undefined,
      roomToken(token),
    ),
  end: (roomId, token) =>
    api.post(
      `/meeting-rooms/${encodeURIComponent(roomId)}/end`,
      undefined,
      roomToken(token),
    ),
  signals: (roomId, token, since = 0) =>
    api.get(
      `/meeting-rooms/${encodeURIComponent(roomId)}/signals?since=${encodeURIComponent(since)}`,
      roomToken(token),
    ),
  sendSignal: (roomId, token, payload) =>
    api.post(
      `/meeting-rooms/${encodeURIComponent(roomId)}/signals`,
      payload,
      roomToken(token),
    ),
};
