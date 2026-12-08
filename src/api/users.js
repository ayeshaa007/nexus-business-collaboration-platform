import { api } from './client';
import buildQuery from './query';

export const usersApi = {
  discover: (params = {}) => api.getPage(`/users${buildQuery(params)}`),
  investors: (params = {}) => api.getPage(`/investors${buildQuery(params)}`),
  entrepreneurs: (params = {}) => api.getPage(`/entrepreneurs${buildQuery(params)}`),
  show: (id) => api.get(`/users/${encodeURIComponent(id)}`),
  profile: () => api.get('/profile'),
  updateProfile: (payload) => api.patch('/profile', payload),
};
