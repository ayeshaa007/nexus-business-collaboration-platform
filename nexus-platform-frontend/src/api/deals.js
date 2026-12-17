import { api } from './client';
import buildQuery from './query';

export const dealsApi = {
  list: (params = {}) => api.getPage(`/deals${buildQuery(params)}`),
  show: (id) => api.get(`/deals/${encodeURIComponent(id)}`),
  create: (payload) => api.post('/deals', payload),
  update: (id, payload) => api.patch(`/deals/${encodeURIComponent(id)}`, payload),
  transition: (id, status) =>
    api.patch(`/deals/${encodeURIComponent(id)}/status`, { status }),
  activity: (id, params = {}) =>
    api.getPage(`/deals/${encodeURIComponent(id)}/activity${buildQuery(params)}`),
  documents: (id, params = {}) =>
    api.getPage(`/deals/${encodeURIComponent(id)}/documents${buildQuery(params)}`),
  linkDocument: (id, documentId) =>
    api.post(`/deals/${encodeURIComponent(id)}/documents`, { documentId }),
  unlinkDocument: (id, documentId) =>
    api.delete(
      `/deals/${encodeURIComponent(id)}/documents/${encodeURIComponent(documentId)}`,
    ),
};
