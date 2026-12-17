import React, { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Check, X, MessageCircle, Ban } from 'lucide-react';
import toast from 'react-hot-toast';
import { Card, CardBody, CardFooter } from '../ui/Card';
import { Avatar } from '../ui/Avatar';
import { Badge } from '../ui/Badge';
import { Button } from '../ui/Button';
import { useAuth } from '../../context/AuthContext';
import { formatDistanceToNow } from 'date-fns';

export const CollaborationRequestCard = ({ request, onStatusUpdate }) => {
  const navigate = useNavigate();
  const { user: currentUser } = useAuth();
  const [isUpdating, setIsUpdating] = useState(false);

  const counterpart = request.counterpart
    ?? (request.sender?.id === currentUser?.id ? request.recipient : request.sender);

  if (!counterpart) return null;

  const isOutgoing = request.isOutgoing ?? request.sender?.id === currentUser?.id;

  const updateStatus = async (status) => {
    if (!onStatusUpdate || isUpdating) return;

    setIsUpdating(true);

    try {
      await onStatusUpdate(request.id, status);
    } catch (error) {
      toast.error(error.message || 'Unable to update the collaboration request.');
    } finally {
      setIsUpdating(false);
    }
  };

  const handleAccept = () => updateStatus('accepted');
  const handleReject = () => updateStatus('declined');
  const handleCancel = () => updateStatus('cancelled');
  const handleMessage = () => navigate(`/chat/${counterpart.id}`);
  const handleViewProfile = () => navigate(`/profile/${counterpart.role}/${counterpart.id}`);

  const getStatusBadge = () => {
    switch (request.status) {
      case 'pending':
        return <Badge variant="warning">Pending</Badge>;
      case 'accepted':
        return <Badge variant="success">Accepted</Badge>;
      case 'declined':
        return <Badge variant="error">Declined</Badge>;
      case 'cancelled':
        return <Badge variant="gray">Cancelled</Badge>;
      default:
        return null;
    }
  };

  return (
    <Card className="transition-all duration-300">
      <CardBody className="flex flex-col">
        <div className="flex justify-between items-start">
          <div className="flex items-start">
            <Avatar
              src={counterpart.avatarUrl}
              alt={counterpart.name}
              size="md"
              status={counterpart.isOnline ? 'online' : 'offline'}
              className="mr-3"
            />
            <div>
              <h3 className="text-md font-semibold text-gray-900">{counterpart.name}</h3>
              <p className="text-sm text-gray-500">
                {isOutgoing ? 'Sent' : 'Received'}{' '}
                {formatDistanceToNow(new Date(request.createdAt), { addSuffix: true })}
              </p>
            </div>
          </div>
          {getStatusBadge()}
        </div>

        <div className="mt-4">
          <p className="text-sm text-gray-600">
            {request.message || 'No message was included with this collaboration request.'}
          </p>
        </div>
      </CardBody>

      <CardFooter className="border-t border-gray-100 bg-gray-50">
        {request.status === 'pending' ? (
          <div className="flex justify-between w-full">
            <div className="space-x-2">
              {isOutgoing ? (
                <Button
                  variant="outline"
                  size="sm"
                  leftIcon={<Ban size={16} />}
                  disabled={isUpdating}
                  onClick={handleCancel}
                >
                  {isUpdating ? 'Cancelling…' : 'Cancel Request'}
                </Button>
              ) : (
                <>
                  <Button
                    variant="outline"
                    size="sm"
                    leftIcon={<X size={16} />}
                    disabled={isUpdating}
                    onClick={handleReject}
                  >
                    Decline
                  </Button>
                  <Button
                    variant="success"
                    size="sm"
                    leftIcon={<Check size={16} />}
                    disabled={isUpdating}
                    onClick={handleAccept}
                  >
                    Accept
                  </Button>
                </>
              )}
            </div>
            <Button
              variant="primary"
              size="sm"
              leftIcon={<MessageCircle size={16} />}
              onClick={handleMessage}
            >
              Message
            </Button>
          </div>
        ) : (
          <div className="flex justify-between w-full">
            <Button
              variant="outline"
              size="sm"
              leftIcon={<MessageCircle size={16} />}
              onClick={handleMessage}
            >
              Message
            </Button>
            <Button variant="primary" size="sm" onClick={handleViewProfile}>
              View Profile
            </Button>
          </div>
        )}
      </CardFooter>
    </Card>
  );
};
