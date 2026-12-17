import React, { useEffect, useState } from 'react';
import {
  AlertCircle, Bell, Briefcase, CalendarDays, ChevronLeft, ChevronRight, DollarSign, MessageCircle, UserPlus,
} from 'lucide-react';
import { formatDistanceToNow } from 'date-fns';
import { Card, CardBody } from '../../components/ui/Card';
import { Avatar } from '../../components/ui/Avatar';
import { Badge } from '../../components/ui/Badge';
import { Button } from '../../components/ui/Button';
import { notificationsApi } from '../../api/notifications';
import { normalizeNotification } from '../../utils/apiModels';

const emptyMeta = { currentPage: 1, lastPage: 1, total: 0, perPage: 20 };

export const NotificationsPage = () => {
  const [notifications, setNotifications] = useState([]);
  const [meta, setMeta] = useState(emptyMeta);
  const [page, setPage] = useState(1);
  const [reloadKey, setReloadKey] = useState(0);
  const [isLoading, setIsLoading] = useState(true);
  const [isMarkingAll, setIsMarkingAll] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    let isActive = true;

    const loadNotifications = async () => {
      setIsLoading(true);
      setError('');

      try {
        const result = await notificationsApi.list({ page, per_page: 20 });
        if (!isActive) return;

        setNotifications((result.data || []).map(normalizeNotification));
        setMeta(result.meta?.pagination ?? emptyMeta);
      } catch (requestError) {
        if (!isActive) return;
        setNotifications([]);
        setError(requestError.message || 'Unable to load notifications.');
      } finally {
        if (isActive) setIsLoading(false);
      }
    };

    loadNotifications();

    return () => {
      isActive = false;
    };
  }, [page, reloadKey]);

  const markRead = async (notification) => {
    if (notification.isRead) return;

    try {
      const updated = await notificationsApi.markRead(notification.id);
      setNotifications((previous) =>
        previous.map((item) =>
          item.id === notification.id ? normalizeNotification(updated) : item
        )
      );
    } catch {
      // A failed read receipt should not interrupt browsing notifications.
    }
  };

  const markAllRead = async () => {
    setIsMarkingAll(true);

    try {
      await notificationsApi.markAllRead();
      setNotifications((previous) =>
        previous.map((item) => ({ ...item, isRead: true, readAt: item.readAt ?? new Date().toISOString() }))
      );
    } catch (requestError) {
      setError(requestError.message || 'Unable to mark notifications as read.');
    } finally {
      setIsMarkingAll(false);
    }
  };

  const getNotificationIcon = (type) => {
    switch (type) {
      case 'message':
        return <MessageCircle size={16} className="text-primary-600" />;
      case 'connection':
      case 'collaboration_request_received':
        return <UserPlus size={16} className="text-secondary-600" />;
      case 'investment':
      case 'collaboration_request_accepted':
      case 'collaboration_request_declined':
      case 'collaboration_request_cancelled':
        return <DollarSign size={16} className="text-accent-600" />;
      case 'deal_proposed':
      case 'deal_status_updated':
      case 'deal_accepted':
      case 'deal_rejected':
      case 'deal_closed':
      case 'deal_document_linked':
        return <Briefcase size={16} className="text-primary-600" />;
      case 'meeting_invited':
      case 'meeting_invitation_accepted':
      case 'meeting_invitation_declined':
      case 'meeting_rescheduled':
      case 'meeting_cancelled':
      case 'meeting_completed':
      case 'meeting_reminder':
        return <CalendarDays size={16} className="text-accent-600" />;
      default:
        return <Bell size={16} className="text-gray-600" />;
    }
  };

  const unreadCount = notifications.filter((notification) => !notification.isRead).length;

  return (
    <div className="space-y-6 animate-fade-in">
      <div className="flex justify-between items-center">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Notifications</h1>
          <p className="text-gray-600">Stay updated with your network activity</p>
        </div>
        <Button
          variant="outline"
          size="sm"
          disabled={isMarkingAll || unreadCount === 0}
          onClick={markAllRead}
        >
          {isMarkingAll ? 'Marking…' : 'Mark all as read'}
        </Button>
      </div>

      {isLoading ? (
        <div className="text-center py-12 text-gray-500">Loading notifications…</div>
      ) : error ? (
        <Card>
          <CardBody className="text-center py-12">
            <AlertCircle size={28} className="mx-auto text-red-500 mb-3" />
            <p className="text-gray-700">{error}</p>
            <Button
              variant="outline"
              className="mt-4"
              onClick={() => setReloadKey((value) => value + 1)}
            >
              Try again
            </Button>
          </CardBody>
        </Card>
      ) : notifications.length === 0 ? (
        <Card>
          <CardBody className="text-center py-12">
            <div className="inline-flex items-center justify-center w-16 h-16 rounded-full bg-gray-100 mb-4">
              <Bell size={24} className="text-gray-500" />
            </div>
            <p className="text-gray-600">You have no notifications yet.</p>
          </CardBody>
        </Card>
      ) : (
        <div className="space-y-4">
          {notifications.map((notification) => (
            <Card
              key={notification.id}
              className={`transition-colors duration-200 ${
                notification.isRead ? '' : 'bg-primary-50'
              } ${notification.isRead ? '' : 'cursor-pointer'}`}
              onClick={() => markRead(notification)}
            >
              <CardBody className="flex items-start p-4">
                {notification.actor ? (
                  <Avatar
                    src={notification.actor.avatarUrl}
                    alt={notification.actor.name}
                    size="md"
                    className="flex-shrink-0 mr-4"
                  />
                ) : (
                  <div className="flex-shrink-0 mr-4 w-10 h-10 rounded-full bg-gray-100 flex items-center justify-center">
                    <Bell size={18} className="text-gray-500" />
                  </div>
                )}

                <div className="flex-1 min-w-0">
                  <div className="flex items-center gap-2">
                    <span className="font-medium text-gray-900">
                      {notification.actor?.name || notification.title}
                    </span>
                    {!notification.isRead && (
                      <Badge variant="primary" size="sm" rounded>
                        New
                      </Badge>
                    )}
                  </div>

                  <p className="text-gray-600 mt-1">{notification.message}</p>

                  <div className="flex items-center gap-2 mt-2 text-sm text-gray-500">
                    {getNotificationIcon(notification.type)}
                    <span>
                      {formatDistanceToNow(new Date(notification.createdAt), { addSuffix: true })}
                    </span>
                  </div>
                </div>
              </CardBody>
            </Card>
          ))}
        </div>
      )}

      {!isLoading && !error && meta.lastPage > 1 && (
        <div className="flex items-center justify-between border-t border-gray-200 pt-4">
          <Button
            variant="outline"
            size="sm"
            leftIcon={<ChevronLeft size={16} />}
            disabled={meta.currentPage <= 1}
            onClick={() => setPage((value) => Math.max(1, value - 1))}
          >
            Previous
          </Button>
          <span className="text-sm text-gray-600">
            Page {meta.currentPage} of {meta.lastPage}
          </span>
          <Button
            variant="outline"
            size="sm"
            rightIcon={<ChevronRight size={16} />}
            disabled={meta.currentPage >= meta.lastPage}
            onClick={() => setPage((value) => Math.min(meta.lastPage, value + 1))}
          >
            Next
          </Button>
        </div>
      )}
    </div>
  );
};
