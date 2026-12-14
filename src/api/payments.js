import { api } from './client';
import buildQuery from './query';

export const paymentsApi = {
  wallet: (params = {}) => api.get(`/wallet${buildQuery(params)}`),
  transactions: (params = {}) =>
    api.getPage(`/wallet/transactions${buildQuery(params)}`),
  deposit: (payload) => api.post('/wallet/deposits', payload),
  withdraw: (payload) => api.post('/wallet/withdrawals', payload),

  escrows: (params = {}) => api.getPage(`/escrows${buildQuery(params)}`),
  escrow: (id) => api.get(`/escrows/${encodeURIComponent(id)}`),
  createEscrow: (dealId, payload) =>
    api.post(`/deals/${encodeURIComponent(dealId)}/escrow`, payload),
  fundEscrow: (id, idempotencyKey) =>
    api.post(`/escrows/${encodeURIComponent(id)}/fund`, { idempotencyKey }),
  requestEscrowRelease: (id) =>
    api.post(`/escrows/${encodeURIComponent(id)}/request-release`),
  releaseEscrow: (id, idempotencyKey) =>
    api.post(`/escrows/${encodeURIComponent(id)}/release`, { idempotencyKey }),
  refundEscrow: (id, idempotencyKey) =>
    api.post(`/escrows/${encodeURIComponent(id)}/refund`, { idempotencyKey }),
  cancelEscrow: (id, reason = '') =>
    api.post(`/escrows/${encodeURIComponent(id)}/cancel`, { reason }),
  escrowActivity: (id, params = {}) =>
    api.getPage(
      `/escrows/${encodeURIComponent(id)}/activity${buildQuery(params)}`,
    ),
};
