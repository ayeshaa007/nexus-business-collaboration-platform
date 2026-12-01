import { api } from './client';
import buildQuery from './query';

export const notificationsApi = {
  list: (params = {}) => api.getPage(`/notifications${buildQuery(params)}`),
  markRead: (id) => api.patch(`/notifications/${encodeURIComponent(id)}/read`),
  markAllRead: () => api.patch('/notifications/read-all'),
};
