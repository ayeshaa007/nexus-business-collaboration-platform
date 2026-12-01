import { api } from './client';
import buildQuery from './query';

export const collaborationApi = {
  list: (params = {}) => api.getPage(`/collaboration-requests${buildQuery(params)}`),
  create: (payload) => api.post('/collaboration-requests', payload),
  updateStatus: (id, status) =>
    api.patch(`/collaboration-requests/${encodeURIComponent(id)}`, { status }),
};
