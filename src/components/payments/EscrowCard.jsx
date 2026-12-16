import React from 'react';
import { ArrowRight, Clock, Lock, ShieldCheck, UserRound } from 'lucide-react';
import { Avatar } from '../ui/Avatar';
import { Badge } from '../ui/Badge';
import {
  escrowRoleLabel,
  escrowStatusLabel,
  escrowStatusVariant,
  formatWalletDate,
  formatWalletMoney,
} from '../../utils/payments';

export const EscrowCard = ({ escrow, onOpen }) => {
  const counterpart = escrow.counterpart;
  const currency = escrow.currency || 'USD';

  return (
    <button
      type="button"
      onClick={() => onOpen?.(escrow)}
      className="w-full rounded-xl border border-gray-200 bg-white p-4 text-left shadow-sm transition hover:border-primary-300 hover:shadow-md"
    >
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          <p className="truncate text-sm font-semibold text-gray-900">
            {escrow.deal?.title || 'Deal escrow'}
          </p>
          <p className="mt-0.5 text-xs text-gray-500">
            {escrowRoleLabel(escrow.viewerRole)} · {formatWalletDate(escrow.createdAt)}
          </p>
        </div>
        <Badge variant={escrowStatusVariant(escrow.status)} size="sm">
          {escrowStatusLabel(escrow.status)}
        </Badge>
      </div>

      <div className="mt-3 flex items-end justify-between gap-3">
        <div className="min-w-0">
          <p className="text-[11px] uppercase tracking-wide text-gray-500">Escrow amount</p>
          <p className="text-lg font-bold text-gray-900">
            {formatWalletMoney(escrow.amount, currency)}
          </p>
        </div>
        <span className="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-medium text-gray-600">
          <Lock size={11} />
          Simulated escrow
        </span>
      </div>

      {escrow.deal && (
        <p className="mt-1 text-[11px] text-gray-500">
          {escrow.isPartial ? 'Partial escrow' : 'Full escrow'} of{' '}
          {formatWalletMoney(
            escrow.deal.proposedAmount,
            escrow.deal.currency || currency,
          )}{' '}
          accepted deal amount
        </p>
      )}

      <div className="mt-3 flex items-center justify-between gap-2 border-t border-gray-100 pt-3">
        <div className="flex min-w-0 items-center gap-2">
          {counterpart ? (
            <Avatar src={counterpart.avatarUrl} alt={counterpart.name} size="sm" />
          ) : (
            <span className="rounded-full bg-gray-100 p-1.5 text-gray-500">
              <UserRound size={14} />
            </span>
          )}
          <div className="min-w-0">
            <p className="truncate text-xs font-medium text-gray-700">
              {counterpart?.name || 'Counterpart'}
            </p>
            <p className="text-[11px] text-gray-400">
              {escrow.activityCount} activity entr{escrow.activityCount === 1 ? 'y' : 'ies'}
            </p>
          </div>
        </div>
        <span className="inline-flex items-center gap-1 text-xs font-medium text-primary-600">
          View <ArrowRight size={13} />
        </span>
      </div>

      {escrow.status === 'pending' && (
        <p className="mt-2 flex items-center gap-1 text-[11px] text-amber-700">
          <Clock size={11} /> Awaiting funder reservation
        </p>
      )}
      {escrow.status === 'funded' && (
        <p className="mt-2 flex items-center gap-1 text-[11px] text-primary-700">
          <ShieldCheck size={11} /> Funds reserved · beneficiary may request release
        </p>
      )}
    </button>
  );
};
