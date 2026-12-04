import { api } from './client';
import buildQuery from './query';

export const documentsApi = {
  list: (params = {}) => api.getPage(`/documents${buildQuery(params)}`),
  show: (id) => api.get(`/documents/${encodeURIComponent(id)}`),
  upload: (formData) => api.upload('/documents', formData),
  remove: (id) => api.delete(`/documents/${encodeURIComponent(id)}`),
  download: (id) => api.download(`/documents/${encodeURIComponent(id)}/download`),
  shares: (id, params = {}) =>
    api.getPage(`/documents/${encodeURIComponent(id)}/shares${buildQuery(params)}`),
  share: (id, payload) => api.post(`/documents/${encodeURIComponent(id)}/shares`, payload),
  revokeShare: (id, shareId) =>
    api.delete(`/documents/${encodeURIComponent(id)}/shares/${encodeURIComponent(shareId)}`),
  activity: (id, params = {}) =>
    api.getPage(`/documents/${encodeURIComponent(id)}/activity${buildQuery(params)}`),
};
