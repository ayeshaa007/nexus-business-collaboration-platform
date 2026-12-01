import React from 'react';
import { formatDistanceToNow } from 'date-fns';
import { Check, CheckCheck } from 'lucide-react';
import { Avatar } from '../ui/Avatar';

const formatTimestamp = (value) => {
  if (!value) return '';

  const date = new Date(value);

  if (Number.isNaN(date.getTime())) return '';

  return formatDistanceToNow(date, { addSuffix: true });
};

export const ChatMessage = ({ message, isCurrentUser }) => {
  const user = message.sender;

  if (!user) return null;

  return (
    <div className={`flex ${isCurrentUser ? 'justify-end' : 'justify-start'} mb-4 animate-fade-in`}>
      {!isCurrentUser && (
        <Avatar src={user.avatarUrl} alt={user.name} size="sm" className="mr-2 self-end" />
      )}

      <div className={`flex flex-col ${isCurrentUser ? 'items-end' : 'items-start'}`}>
        <div
          className={`max-w-xs sm:max-w-md px-4 py-2 rounded-lg ${
            isCurrentUser
              ? 'bg-primary-600 text-white rounded-br-none'
              : 'bg-gray-100 text-gray-800 rounded-bl-none'
          }`}
        >
          <p className="text-sm whitespace-pre-wrap break-words">{message.body}</p>
        </div>
        <div className="flex items-center space-x-1 mt-1">
          <span className="text-xs text-gray-500">{formatTimestamp(message.createdAt)}</span>
          {isCurrentUser && (
            <span
              className={`inline-flex items-center text-xs ${
                message.isRead ? 'text-primary-600' : 'text-gray-400'
              }`}
              title={message.isRead ? 'Read' : 'Sent'}
              aria-label={message.isRead ? 'Read' : 'Sent'}
            >
              {message.isRead ? <CheckCheck size={14} /> : <Check size={14} />}
            </span>
          )}
        </div>
      </div>

      {isCurrentUser && (
        <Avatar src={user.avatarUrl} alt={user.name} size="sm" className="ml-2 self-end" />
      )}
    </div>
  );
};
