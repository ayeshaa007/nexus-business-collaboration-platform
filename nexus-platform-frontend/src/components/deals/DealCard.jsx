import React from 'react';
import { Calendar, GripVertical } from 'lucide-react';
import { Avatar } from '../ui/Avatar';
import { Badge } from '../ui/Badge';
import {
  dealRoleLabel,
  dealStatusVariant,
  formatDealDate,
  formatDealMoney,
} from '../../utils/deals';

export const DealCard = ({ deal, onOpen, onDragStart, onDragEnd, isDragging }) => {
  const canDrag = Boolean(deal.permissions?.transition);
  const counterpart = deal.counterpart;

  return (
    <div
      role="button"
      tabIndex={0}
      draggable={canDrag}
      onDragStart={(event) => onDragStart?.(event, deal)}
      onDragEnd={(event) => onDragEnd?.(event, deal)}
      onClick={() => onOpen?.(deal)}
      onKeyDown={(event) => {
        if (event.key === 'Enter' || event.key === ' ') {
          event.preventDefault();
          onOpen?.(deal);
        }
      }}
      className={`group rounded-lg border bg-white p-3 shadow-sm transition ${
        canDrag ? 'cursor-grab active:cursor-grabbing' : 'cursor-pointer'
      } hover:border-primary-300 hover:shadow-md ${
        isDragging ? 'opacity-50 ring-2 ring-primary-300' : 'border-gray-200'
      }`}
    >
      <div className="flex items-start justify-between gap-2">
        <p className="break-words text-sm font-semibold text-gray-900">{deal.title}</p>
        {canDrag && (
          <GripVertical
            size={14}
            className="mt-0.5 flex-shrink-0 text-gray-300 group-hover:text-gray-400"
          />
        )}
      </div>

      <div className="mt-2 flex items-center gap-2 min-w-0">
        <Avatar
          src={counterpart?.avatarUrl}
          alt={counterpart?.name || 'Counterpart'}
          size="xs"
          className="flex-shrink-0"
        />
        <div className="min-w-0">
          <p className="truncate text-xs font-medium text-gray-700">
            {counterpart?.name || 'Unknown participant'}
          </p>
          <p className="text-[11px] text-gray-500">
            {dealRoleLabel(counterpart?.role || deal.viewerRole)}
          </p>
        </div>
      </div>

      <div className="mt-3 flex items-center justify-between gap-2">
        <span className="text-sm font-semibold text-gray-900">
          {formatDealMoney(deal.proposedAmount, deal.currency)}
        </span>
        <Badge variant={dealStatusVariant(deal.status)} size="sm">
          {deal.statusLabel}
        </Badge>
      </div>

      <div className="mt-2 flex items-center justify-between gap-2 text-[11px] text-gray-500">
        <span className="inline-flex items-center gap-1 min-w-0">
          <Calendar size={11} className="flex-shrink-0" />
          <span className="truncate">
            {deal.expectedCloseDate
              ? `Closes ${formatDealDate(deal.expectedCloseDate)}`
              : 'No close date'}
          </span>
        </span>
        <span className="flex-shrink-0">{formatDealDate(deal.lastActivityAt)}</span>
      </div>
    </div>
  );
};
