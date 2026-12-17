import React from 'react';
import { Loader2, MessageCircle, RefreshCw } from 'lucide-react';
import { useAuth } from '../../context/AuthContext';
import { useConversations } from '../../hooks/useConversations';
import { ChatUserList } from '../../components/chat/ChatUserList';
import { Button } from '../../components/ui/Button';

export const MessagesPage = () => {
  const { user } = useAuth();
  const { conversations, isLoading, error, refresh } = useConversations({ enabled: Boolean(user) });

  if (!user) return null;

  return (
    <div className="h-[calc(100vh-8rem)] bg-white rounded-lg shadow-sm border border-gray-200 overflow-hidden animate-fade-in">
      {isLoading ? (
        <div className="h-full flex flex-col items-center justify-center p-8">
          <Loader2 size={32} className="text-primary-600 animate-spin" />
          <p className="text-gray-600 mt-3">Loading your conversations...</p>
        </div>
      ) : error ? (
        <div className="h-full flex flex-col items-center justify-center p-8">
          <div className="bg-red-50 p-6 rounded-full mb-4">
            <MessageCircle size={32} className="text-red-400" />
          </div>
          <h2 className="text-xl font-medium text-gray-900">Unable to load messages</h2>
          <p className="text-gray-600 text-center mt-2">
            {error.message || 'Please check your connection and try again.'}
          </p>
          <Button variant="primary" size="sm" className="mt-4" onClick={() => refresh()}>
            <RefreshCw size={16} className="mr-2" />
            Try again
          </Button>
        </div>
      ) : conversations.length > 0 ? (
        <ChatUserList conversations={conversations} />
      ) : (
        <div className="h-full flex flex-col items-center justify-center p-8">
          <div className="bg-gray-100 p-6 rounded-full mb-4">
            <MessageCircle size={32} className="text-gray-400" />
          </div>
          <h2 className="text-xl font-medium text-gray-900">No messages yet</h2>
          <p className="text-gray-600 text-center mt-2">
            Start connecting with entrepreneurs and investors to begin conversations
          </p>
        </div>
      )}
    </div>
  );
};
