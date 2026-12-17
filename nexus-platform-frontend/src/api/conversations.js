import { api } from './client';
import buildQuery from './query';

export const conversationsApi = {
  list: (params = {}) => api.getPage(`/conversations${buildQuery(params)}`),
  // Idempotent: returns the existing direct thread when one already exists.
  create: (participantId) => api.post('/conversations', { participantId }),
  show: (id) => api.get(`/conversations/${encodeURIComponent(id)}`),
  messages: (id, params = {}) =>
    api.getPage(`/conversations/${encodeURIComponent(id)}/messages${buildQuery(params)}`),
  sendMessage: (id, body) =>
    api.post(`/conversations/${encodeURIComponent(id)}/messages`, { body }),
  markRead: (id) => api.patch(`/conversations/${encodeURIComponent(id)}/read`),
};
