import React, { useCallback, useEffect, useRef, useState } from 'react';
import { useParams } from 'react-router-dom';
import { Loader2, MessageCircle, RefreshCw, Send, Phone, Video, Info, Smile } from 'lucide-react';
import { Avatar } from '../../components/ui/Avatar';
import { Button } from '../../components/ui/Button';
import { Input } from '../../components/ui/Input';
import { ChatMessage } from '../../components/chat/ChatMessage';
import { ChatUserList } from '../../components/chat/ChatUserList';
import { useAuth } from '../../context/AuthContext';
import { useConversations } from '../../hooks/useConversations';
import { conversationsApi } from '../../api/conversations';
import { normalizeConversation, normalizeMessage } from '../../utils/apiModels';
import {
  apiErrorMessage,
  normalizeFieldErrors,
  validateMessageForm,
} from '../../utils/validation';

const MESSAGE_POLL_INTERVAL_MS = 8000;
const MESSAGE_PAGE_SIZE = 50;

const describeError = (error) => {
  if (!error) return 'Something went wrong.';

  const fieldErrors = error.errors ? Object.values(error.errors).flat() : [];

  return fieldErrors[0] || apiErrorMessage(error, 'Something went wrong.');
};

// ULIDs sort lexicographically in creation order, so this keeps the thread stable.
const mergeMessages = (current, incoming) => {
  const byId = new Map(current.map((message) => [message.id, message]));

  incoming.forEach((message) => byId.set(message.id, message));

  return Array.from(byId.values()).sort((a, b) => (a.id < b.id ? -1 : a.id > b.id ? 1 : 0));
};

const messagesAreEqual = (first, second) =>
  first.length === second.length &&
  first.every(
    (message, index) =>
      message.id === second[index].id && message.isRead === second[index].isRead,
  );

export const ChatPage = () => {
  const { userId } = useParams();
  const { user: currentUser } = useAuth();
  const {
    conversations,
    isLoading: conversationsLoading,
    error: conversationsError,
    refresh: refreshConversations,
  } = useConversations({ enabled: Boolean(currentUser) });

  const [conversation, setConversation] = useState(null);
  const [messages, setMessages] = useState([]);
  const [isLoadingConversation, setIsLoadingConversation] = useState(Boolean(userId));
  const [conversationError, setConversationError] = useState(null);
  const [newMessage, setNewMessage] = useState('');
  const [isSending, setIsSending] = useState(false);
  const [sendError, setSendError] = useState(null);
  const [sendFieldError, setSendFieldError] = useState('');
  const [reloadToken, setReloadToken] = useState(0);

  const messagesEndRef = useRef(null);
  const previousMessageCountRef = useRef(0);
  const lastMarkedMessageIdRef = useRef(null);

  // Resolve the /chat/:userId route into a conversation and load its latest messages.
  useEffect(() => {
    if (!currentUser || !userId) {
      setConversation(null);
      setMessages([]);
      setIsLoadingConversation(false);
      setConversationError(null);
      return undefined;
    }

    let isActive = true;

    setIsLoadingConversation(true);
    setConversationError(null);
    setSendError(null);
    setSendFieldError('');
    setConversation(null);
    setMessages([]);
    lastMarkedMessageIdRef.current = null;
    previousMessageCountRef.current = 0;

    const resolveConversation = async () => {
      try {
        // Idempotent: the API returns the existing direct thread when one exists.
        const resolved = normalizeConversation(await conversationsApi.create(userId));

        if (!isActive) return;

        setConversation(resolved);

        const page = await conversationsApi.messages(resolved.id, {
          per_page: MESSAGE_PAGE_SIZE,
        });

        if (!isActive) return;

        setMessages((page.data ?? []).map(normalizeMessage));
      } catch (error) {
        if (isActive) {
          setConversationError(error);
        }
      } finally {
        if (isActive) {
          setIsLoadingConversation(false);
        }
      }
    };

    resolveConversation();

    return () => {
      isActive = false;
    };
  }, [currentUser, userId, reloadToken]);

  // Poll the open thread for new messages and updated read receipts.
  useEffect(() => {
    if (!conversation?.id) return undefined;

    let isActive = true;

    const poll = async () => {
      if (document.visibilityState !== 'visible') return;

      try {
        const page = await conversationsApi.messages(conversation.id, {
          per_page: MESSAGE_PAGE_SIZE,
        });

        if (!isActive) return;

        const incoming = (page.data ?? []).map(normalizeMessage);

        setMessages((previous) => {
          const merged = mergeMessages(previous, incoming);

          return messagesAreEqual(merged, previous) ? previous : merged;
        });
      } catch {
        // Keep the last known thread on transient polling failures.
      }
    };

    const interval = setInterval(poll, MESSAGE_POLL_INTERVAL_MS);

    return () => {
      isActive = false;
      clearInterval(interval);
    };
  }, [conversation?.id]);

  // Mark incoming messages as read once they are visible to the user.
  useEffect(() => {
    if (!conversation?.id || !currentUser) return;

    const latestIncoming = [...messages]
      .reverse()
      .find((message) => message.senderId !== currentUser.id);

    if (!latestIncoming || lastMarkedMessageIdRef.current === latestIncoming.id) return;

    lastMarkedMessageIdRef.current = latestIncoming.id;

    conversationsApi
      .markRead(conversation.id)
      .then((data) => {
        if (data) {
          const updated = normalizeConversation(data);

          setConversation((previous) =>
            previous && previous.id === updated.id ? updated : previous,
          );
        }
        refreshConversations({ silent: true });
      })
      .catch(() => {
        // A failed receipt is not fatal; the next poll retries naturally.
      });
  }, [conversation?.id, currentUser, messages, refreshConversations]);

  useEffect(() => {
    if (messages.length > previousMessageCountRef.current) {
      messagesEndRef.current?.scrollIntoView({ behavior: 'smooth' });
    }

    previousMessageCountRef.current = messages.length;
  }, [messages]);

  const handleSendMessage = async (event) => {
    event.preventDefault();

    if (!conversation?.id || isSending) return;

    const validationErrors = validateMessageForm({ body: newMessage });
    setSendFieldError(validationErrors.body || '');
    setSendError(null);

    if (validationErrors.body) return;

    const body = newMessage.trim();
    setIsSending(true);

    try {
      const sent = normalizeMessage(await conversationsApi.sendMessage(conversation.id, body));

      setMessages((previous) =>
        previous.some((message) => message.id === sent.id) ? previous : [...previous, sent],
      );
      setNewMessage('');
      setSendFieldError('');
      refreshConversations({ silent: true });
    } catch (error) {
      const fieldErrors = normalizeFieldErrors(error);
      if (fieldErrors.body) {
        setSendFieldError(fieldErrors.body);
      } else {
        setSendError(apiErrorMessage(error, 'Unable to send your message. Please try again.'));
      }
    } finally {
      setIsSending(false);
    }
  };

  const handleRetry = useCallback(() => {
    setReloadToken((token) => token + 1);
  }, []);

  if (!currentUser) return null;

  const chatPartner = conversation?.counterpart ?? null;

  const renderMainArea = () => {
    if (!userId) {
      return (
        <div className="h-full flex flex-col items-center justify-center p-4">
          <div className="bg-gray-100 p-6 rounded-full mb-4">
            <MessageCircle size={48} className="text-gray-400" />
          </div>
          <h2 className="text-xl font-medium text-gray-700">Select a conversation</h2>
          <p className="text-gray-500 mt-2 text-center">
            Choose a contact from the list to start chatting
          </p>
        </div>
      );
    }

    if (isLoadingConversation) {
      return (
        <div className="h-full flex flex-col items-center justify-center p-4">
          <Loader2 size={32} className="text-primary-600 animate-spin" />
          <p className="text-gray-600 mt-3">Loading conversation...</p>
        </div>
      );
    }

    if (conversationError) {
      return (
        <div className="h-full flex flex-col items-center justify-center p-4">
          <div className="bg-red-50 p-6 rounded-full mb-4">
            <MessageCircle size={40} className="text-red-400" />
          </div>
          <h2 className="text-xl font-medium text-gray-900">Unable to open this conversation</h2>
          <p className="text-gray-600 mt-2 text-center">{describeError(conversationError)}</p>
          <Button variant="primary" size="sm" className="mt-4" onClick={handleRetry}>
            <RefreshCw size={16} className="mr-2" />
            Try again
          </Button>
        </div>
      );
    }

    if (!chatPartner) {
      return (
        <div className="h-full flex flex-col items-center justify-center p-4">
          <div className="bg-gray-100 p-6 rounded-full mb-4">
            <MessageCircle size={48} className="text-gray-400" />
          </div>
          <h2 className="text-xl font-medium text-gray-700">Select a conversation</h2>
          <p className="text-gray-500 mt-2 text-center">
            Choose a contact from the list to start chatting
          </p>
        </div>
      );
    }

    return (
      <>
        {/* Chat header */}
        <div className="border-b border-gray-200 p-4 flex justify-between items-center">
          <div className="flex items-center">
            <Avatar
              src={chatPartner.avatarUrl}
              alt={chatPartner.name}
              size="md"
              status={chatPartner.isOnline ? 'online' : 'offline'}
              className="mr-3"
            />
            <div>
              <h2 className="text-lg font-medium text-gray-900">{chatPartner.name}</h2>
              <p className="text-sm text-gray-500 capitalize">{chatPartner.role}</p>
            </div>
          </div>

          <div className="flex space-x-2">
            <Button variant="ghost" size="sm" className="rounded-full p-2" aria-label="Voice call">
              <Phone size={18} />
            </Button>
            <Button variant="ghost" size="sm" className="rounded-full p-2" aria-label="Video call">
              <Video size={18} />
            </Button>
            <Button variant="ghost" size="sm" className="rounded-full p-2" aria-label="Info">
              <Info size={18} />
            </Button>
          </div>
        </div>

        {/* Messages container */}
        <div className="flex-1 p-4 overflow-y-auto bg-gray-50">
          {messages.length > 0 ? (
            <div className="space-y-4">
              {messages.map((message) => (
                <ChatMessage
                  key={message.id}
                  message={message}
                  isCurrentUser={message.senderId === currentUser.id}
                />
              ))}
              <div ref={messagesEndRef} />
            </div>
          ) : (
            <div className="h-full flex flex-col items-center justify-center">
              <div className="bg-gray-100 p-4 rounded-full mb-4">
                <MessageCircle size={32} className="text-gray-400" />
              </div>
              <h3 className="text-lg font-medium text-gray-700">No messages yet</h3>
              <p className="text-gray-500 mt-1">Send a message to start the conversation</p>
            </div>
          )}
        </div>

        {/* Message input */}
        <div className="border-t border-gray-200 p-4">
          {sendError && (
            <p role="alert" className="text-sm text-error-600 mb-2">
              {sendError}
            </p>
          )}
          <form onSubmit={handleSendMessage} className="flex space-x-2 items-start" noValidate>
            <Button
              type="button"
              variant="ghost"
              size="sm"
              className="rounded-full p-2 mt-0.5"
              aria-label="Add emoji"
            >
              <Smile size={20} />
            </Button>
            <Input
              type="text"
              aria-label="Message"
              placeholder="Type a message..."
              value={newMessage}
              onChange={(event) => {
                setNewMessage(event.target.value);
                setSendFieldError('');
                setSendError(null);
              }}
              onBlur={() => {
                if (newMessage.trim()) {
                  const message = validateMessageForm({ body: newMessage }).body || '';
                  setSendFieldError(message);
                }
              }}
              error={sendFieldError}
              maxLength={5000}
              disabled={isSending}
              fullWidth
              className="flex-1"
            />
            <Button
              type="submit"
              size="sm"
              disabled={isSending}
              isLoading={isSending}
              className="rounded-full p-2 w-10 h-10 flex items-center justify-center mt-0.5"
              aria-label="Send message"
            >
              <Send size={18} />
            </Button>
          </form>
        </div>
      </>
    );
  };

  return (
    <div className="flex h-[calc(100vh-4rem)] bg-white border border-gray-200 rounded-lg overflow-hidden animate-fade-in">
      {/* Conversations sidebar */}
      <div className="hidden md:block w-1/3 lg:w-1/4 border-r border-gray-200">
        {conversationsLoading && conversations.length === 0 ? (
          <div className="h-full flex flex-col items-center justify-center p-4">
            <Loader2 size={24} className="text-primary-600 animate-spin" />
            <p className="text-sm text-gray-500 mt-2">Loading...</p>
          </div>
        ) : conversationsError && conversations.length === 0 ? (
          <div className="h-full flex flex-col items-center justify-center p-4 text-center">
            <p className="text-sm text-gray-500">
              {conversationsError.message || 'Unable to load conversations.'}
            </p>
            <Button variant="link" size="sm" className="mt-2" onClick={() => refreshConversations()}>
              Try again
            </Button>
          </div>
        ) : (
          <ChatUserList conversations={conversations} />
        )}
      </div>

      {/* Main chat area */}
      <div className="flex-1 flex flex-col">{renderMainArea()}</div>
    </div>
  );
};
