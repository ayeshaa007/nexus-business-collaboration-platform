import React, { useEffect, useRef, useState } from 'react';
import { useParams, Link } from 'react-router-dom';
import {
  MessageCircle, Users, Calendar, Building2, MapPin,
  UserCircle, FileText, DollarSign, Send, AlertCircle, X,
} from 'lucide-react';
import toast from 'react-hot-toast';
import { Avatar } from '../../components/ui/Avatar';
import { Button } from '../../components/ui/Button';
import { Card, CardBody, CardHeader } from '../../components/ui/Card';
import { Badge } from '../../components/ui/Badge';
import { Textarea } from '../../components/ui/Textarea';
import { FormAlert } from '../../components/ui/FormAlert';
import { useAuth } from '../../context/AuthContext';
import { usersApi } from '../../api/users';
import { collaborationApi } from '../../api/collaboration';
import { normalizeUser } from '../../utils/apiModels';
import {
  apiErrorMessage,
  normalizeFieldErrors,
  validateCollaborationRequestForm,
} from '../../utils/validation';

export const EntrepreneurProfile = () => {
  const { id } = useParams();
  const { user: currentUser } = useAuth();
  const [entrepreneur, setEntrepreneur] = useState(null);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState('');
  const [notFound, setNotFound] = useState(false);
  const [requested, setRequested] = useState(false);
  const [isSending, setIsSending] = useState(false);
  const [existingRequestStatus, setExistingRequestStatus] = useState(null);
  const [requestModalOpen, setRequestModalOpen] = useState(false);
  const [requestMessage, setRequestMessage] = useState('');
  const [requestFieldErrors, setRequestFieldErrors] = useState({});
  const [requestFormError, setRequestFormError] = useState('');
  const requestMessageRef = useRef(null);

  useEffect(() => {
    let isActive = true;

    const loadProfile = async () => {
      setIsLoading(true);
      setError('');
      setNotFound(false);

      try {
        const [userData, outgoing] = await Promise.all([
          usersApi.show(id),
          collaborationApi.list({ type: 'outgoing', per_page: 50 }).catch(() => ({ data: [] })),
        ]);

        if (!isActive) return;

        const normalized = normalizeUser(userData);

        if (!normalized || normalized.role !== 'entrepreneur') {
          setNotFound(true);
          return;
        }

        setEntrepreneur(normalized);

        const existing = (outgoing.data || [])
          .map((request) => request)
          .find((request) => {
            const counterpart = request.sender?.id === currentUser?.id ? request.recipient : request.sender;
            return counterpart?.id === normalized.id;
          });

        setExistingRequestStatus(existing?.status ?? null);
      } catch (requestError) {
        if (!isActive) return;

        if (requestError.status === 404 || requestError.status === 403) {
          setNotFound(true);
        } else {
          setError(requestError.message || 'Unable to load this profile.');
        }
      } finally {
        if (isActive) setIsLoading(false);
      }
    };

    if (id) {
      loadProfile();
    }

    return () => {
      isActive = false;
    };
  }, [id, currentUser?.id]);

  if (isLoading) {
    return <div className="text-center py-12 text-gray-500">Loading profile…</div>;
  }

  if (error) {
    return (
      <div className="text-center py-12">
        <AlertCircle size={28} className="mx-auto text-red-500 mb-3" />
        <h2 className="text-2xl font-bold text-gray-900">Unable to load profile</h2>
        <p className="text-gray-600 mt-2">{error}</p>
      </div>
    );
  }

  if (notFound || !entrepreneur || entrepreneur.role !== 'entrepreneur') {
    return (
      <div className="text-center py-12">
        <h2 className="text-2xl font-bold text-gray-900">Entrepreneur not found</h2>
        <p className="text-gray-600 mt-2">
          The entrepreneur profile you're looking for doesn't exist or has been removed.
        </p>
        <Link to="/dashboard/investor">
          <Button variant="outline" className="mt-4">Back to Dashboard</Button>
        </Link>
      </div>
    );
  }

  const isCurrentUser = currentUser?.id === entrepreneur.id;
  const isInvestor = currentUser?.role === 'investor';
  const hasRequestedCollaboration =
    requested || existingRequestStatus === 'pending' || existingRequestStatus === 'accepted';

  const openRequestModal = () => {
    if (!isInvestor || !currentUser || !id || isSending || hasRequestedCollaboration) return;

    setRequestMessage(
      `I'm interested in learning more about ${entrepreneur.startupName || 'your startup'} and would like to explore potential investment opportunities.`,
    );
    setRequestFieldErrors({});
    setRequestFormError('');
    setRequestModalOpen(true);
  };

  const closeRequestModal = () => {
    if (isSending) return;
    setRequestModalOpen(false);
    setRequestFieldErrors({});
    setRequestFormError('');
  };

  const handleRequestMessageBlur = () => {
    const message = validateCollaborationRequestForm({ message: requestMessage }).message || '';
    setRequestFieldErrors((previous) => ({ ...previous, message: message || undefined }));
  };

  const handleSendRequest = async (event) => {
    event.preventDefault();
    if (!isInvestor || !currentUser || !id || isSending || hasRequestedCollaboration) return;

    setRequestFormError('');
    const validationErrors = validateCollaborationRequestForm({ message: requestMessage });
    setRequestFieldErrors(validationErrors);

    if (Object.keys(validationErrors).length > 0) {
      requestMessageRef.current?.focus();
      return;
    }

    setIsSending(true);

    try {
      await collaborationApi.create({
        recipientId: id,
        message: requestMessage.trim() || undefined,
      });
      setRequested(true);
      setRequestModalOpen(false);
      toast.success('Collaboration request sent.');
    } catch (requestError) {
      const serverErrors = normalizeFieldErrors(requestError);
      const nextFieldErrors = {};

      if (serverErrors.message) {
        nextFieldErrors.message = serverErrors.message;
      }

      setRequestFieldErrors(nextFieldErrors);
      const recipientError =
        serverErrors.recipientId || serverErrors.recipient || serverErrors.recipient_id;
      setRequestFormError(
        recipientError ||
          (Object.keys(nextFieldErrors).length === 0
            ? apiErrorMessage(requestError, 'Unable to send the collaboration request.')
            : ''),
      );
    } finally {
      setIsSending(false);
    }
  };

  return (
    <div className="space-y-6 animate-fade-in">
      {/* Profile header */}
      <Card>
        <CardBody className="sm:flex sm:items-start sm:justify-between p-6">
          <div className="sm:flex sm:space-x-6">
            <Avatar
              src={entrepreneur.avatarUrl}
              alt={entrepreneur.name}
              size="xl"
              status={entrepreneur.isOnline ? 'online' : 'offline'}
              className="mx-auto sm:mx-0"
            />
            <div className="mt-4 sm:mt-0 text-center sm:text-left">
              <h1 className="text-2xl font-bold text-gray-900">{entrepreneur.name}</h1>
              <p className="text-gray-600 flex items-center justify-center sm:justify-start mt-1">
                <Building2 size={16} className="mr-1" />
                Founder at {entrepreneur.startupName || 'their startup'}
              </p>
              <div className="flex flex-wrap gap-2 justify-center sm:justify-start mt-3">
                {entrepreneur.industry && <Badge variant="primary">{entrepreneur.industry}</Badge>}
                {entrepreneur.location && (
                  <Badge variant="gray">
                    <MapPin size={14} className="mr-1" />
                    {entrepreneur.location}
                  </Badge>
                )}
                {entrepreneur.foundedYear && (
                  <Badge variant="accent">
                    <Calendar size={14} className="mr-1" />
                    Founded {entrepreneur.foundedYear}
                  </Badge>
                )}
                {entrepreneur.teamSize && (
                  <Badge variant="secondary">
                    <Users size={14} className="mr-1" />
                    {entrepreneur.teamSize} team members
                  </Badge>
                )}
              </div>
            </div>
          </div>

          <div className="mt-6 sm:mt-0 flex flex-col sm:flex-row gap-2 justify-center sm:justify-end">
            {!isCurrentUser && (
              <>
                <Link to={`/chat/${entrepreneur.id}`}>
                  <Button variant="outline" leftIcon={<MessageCircle size={18} />}>
                    Message
                  </Button>
                </Link>
                {isInvestor && (
                  <Button
                    leftIcon={<Send size={18} />}
                    disabled={hasRequestedCollaboration || isSending}
                    onClick={openRequestModal}
                  >
                    {hasRequestedCollaboration ? 'Request Sent' : 'Request Collaboration'}
                  </Button>
                )}
              </>
            )}
            {isCurrentUser && (
              <Link to="/settings">
                <Button variant="outline" leftIcon={<UserCircle size={18} />}>
                  Edit Profile
                </Button>
              </Link>
            )}
          </div>
        </CardBody>
      </Card>

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Left: main content */}
        <div className="lg:col-span-2 space-y-6">
          <Card>
            <CardHeader>
              <h2 className="text-lg font-medium text-gray-900">About</h2>
            </CardHeader>
            <CardBody>
              <p className="text-gray-700">{entrepreneur.bio || 'No biography has been added yet.'}</p>
            </CardBody>
          </Card>

          <Card>
            <CardHeader>
              <h2 className="text-lg font-medium text-gray-900">Startup Overview</h2>
            </CardHeader>
            <CardBody>
              <div className="space-y-4">
                <div>
                  <h3 className="text-md font-medium text-gray-900">Problem Statement</h3>
                  <p className="text-gray-700 mt-1">
                    {entrepreneur.pitchSummary?.split('.')[0] || 'Startup summary coming soon'}.
                  </p>
                </div>
                <div>
                  <h3 className="text-md font-medium text-gray-900">Solution</h3>
                  <p className="text-gray-700 mt-1">{entrepreneur.pitchSummary || 'No pitch summary yet.'}</p>
                </div>
                <div>
                  <h3 className="text-md font-medium text-gray-900">Market Opportunity</h3>
                  <p className="text-gray-700 mt-1">
                    The {entrepreneur.industry || 'target'} market is experiencing significant growth, with a
                    projected CAGR of 14.5% through 2027. Our solution addresses key pain points in
                    this expanding market.
                  </p>
                </div>
                <div>
                  <h3 className="text-md font-medium text-gray-900">Competitive Advantage</h3>
                  <p className="text-gray-700 mt-1">
                    Unlike our competitors, we offer a unique approach that combines innovative
                    technology with deep industry expertise, resulting in superior outcomes for our
                    customers.
                  </p>
                </div>
              </div>
            </CardBody>
          </Card>

          <Card>
            <CardHeader className="flex justify-between items-center">
              <h2 className="text-lg font-medium text-gray-900">Team</h2>
              <span className="text-sm text-gray-500">{entrepreneur.teamSize || 0} members</span>
            </CardHeader>
            <CardBody>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div className="flex items-center p-3 border border-gray-200 rounded-md">
                  <Avatar src={entrepreneur.avatarUrl} alt={entrepreneur.name} size="md" className="mr-3" />
                  <div>
                    <h3 className="text-sm font-medium text-gray-900">{entrepreneur.name}</h3>
                    <p className="text-xs text-gray-500">Founder & CEO</p>
                  </div>
                </div>
                <div className="flex items-center p-3 border border-gray-200 rounded-md">
                  <Avatar
                    src="https://images.pexels.com/photos/2379005/pexels-photo-2379005.jpeg"
                    alt="Alex Johnson"
                    size="md"
                    className="mr-3"
                  />
                  <div>
                    <h3 className="text-sm font-medium text-gray-900">Alex Johnson</h3>
                    <p className="text-xs text-gray-500">CTO</p>
                  </div>
                </div>
                <div className="flex items-center p-3 border border-gray-200 rounded-md">
                  <Avatar
                    src="https://images.pexels.com/photos/773371/pexels-photo-773371.jpeg"
                    alt="Jessica Chen"
                    size="md"
                    className="mr-3"
                  />
                  <div>
                    <h3 className="text-sm font-medium text-gray-900">Jessica Chen</h3>
                    <p className="text-xs text-gray-500">Head of Product</p>
                  </div>
                </div>
                {entrepreneur.teamSize > 3 && (
                  <div className="flex items-center justify-center p-3 border border-dashed border-gray-200 rounded-md">
                    <p className="text-sm text-gray-500">
                      + {entrepreneur.teamSize - 3} more team members
                    </p>
                  </div>
                )}
              </div>
            </CardBody>
          </Card>
        </div>

        {/* Right: sidebar */}
        <div className="space-y-6">
          <Card>
            <CardHeader>
              <h2 className="text-lg font-medium text-gray-900">Funding</h2>
            </CardHeader>
            <CardBody>
              <div className="space-y-4">
                <div>
                  <span className="text-sm text-gray-500">Current Round</span>
                  <div className="flex items-center mt-1">
                    <DollarSign size={18} className="text-accent-600 mr-1" />
                    <p className="text-lg font-semibold text-gray-900">
                      {entrepreneur.fundingNeeded || 'Not specified'}
                    </p>
                  </div>
                </div>
                <div>
                  <span className="text-sm text-gray-500">Valuation</span>
                  <p className="text-md font-medium text-gray-900">$8M - $12M</p>
                </div>
                <div>
                  <span className="text-sm text-gray-500">Previous Funding</span>
                  <p className="text-md font-medium text-gray-900">$750K Seed (2022)</p>
                </div>
                <div className="pt-3 border-t border-gray-100">
                  <span className="text-sm text-gray-500">Funding Timeline</span>
                  <div className="mt-2 space-y-2">
                    {[
                      ['Pre-seed', 'bg-green-100 text-green-800', 'Completed'],
                      ['Seed', 'bg-green-100 text-green-800', 'Completed'],
                      ['Series A', 'bg-yellow-100 text-yellow-800', 'In Progress'],
                    ].map(([stage, cls, label]) => (
                      <div key={stage} className="flex justify-between items-center">
                        <span className="text-xs font-medium">{stage}</span>
                        <span className={`text-xs px-2 py-0.5 rounded-full ${cls}`}>{label}</span>
                      </div>
                    ))}
                  </div>
                </div>
              </div>
            </CardBody>
          </Card>

          <Card>
            <CardHeader>
              <h2 className="text-lg font-medium text-gray-900">Documents</h2>
            </CardHeader>
            <CardBody>
              <div className="space-y-3">
                {[
                  ['Pitch Deck', 'Updated 2 months ago'],
                  ['Business Plan', 'Updated 1 month ago'],
                  ['Financial Projections', 'Updated 2 weeks ago'],
                ].map(([docName, updated]) => (
                  <div
                    key={docName}
                    className="flex items-center p-3 border border-gray-200 rounded-md hover:bg-gray-50 transition-colors"
                  >
                    <div className="p-2 bg-primary-50 rounded-md mr-3">
                      <FileText size={18} className="text-primary-700" />
                    </div>
                    <div className="flex-1">
                      <h3 className="text-sm font-medium text-gray-900">{docName}</h3>
                      <p className="text-xs text-gray-500">{updated}</p>
                    </div>
                    <Button variant="outline" size="sm">View</Button>
                  </div>
                ))}
              </div>

              {!isCurrentUser && isInvestor && (
                <div className="mt-4 pt-4 border-t border-gray-100">
                  <p className="text-sm text-gray-500">
                    Request access to detailed documents and financials by sending a collaboration
                    request.
                  </p>
                  <Button
                    className="mt-3 w-full"
                    disabled={hasRequestedCollaboration || isSending}
                    onClick={openRequestModal}
                  >
                    {hasRequestedCollaboration ? 'Request Sent' : 'Request Collaboration'}
                  </Button>
                </div>
              )}
            </CardBody>
          </Card>
        </div>
      </div>

      {requestModalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="w-full max-w-lg rounded-2xl bg-white shadow-2xl">
            <div className="flex items-start justify-between border-b border-gray-200 px-5 py-4">
              <div>
                <h3 className="text-lg font-semibold text-gray-900">Request collaboration</h3>
                <p className="text-xs text-gray-500">
                  Send a collaboration request to {entrepreneur.name}.
                </p>
              </div>
              <button
                type="button"
                onClick={closeRequestModal}
                className="rounded-full p-1 hover:bg-gray-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
                aria-label="Close collaboration request"
              >
                <X size={20} aria-hidden="true" />
              </button>
            </div>
            <form onSubmit={handleSendRequest} className="space-y-4 p-5" noValidate>
              {requestFormError && <FormAlert>{requestFormError}</FormAlert>}
              <Textarea
                ref={requestMessageRef}
                label="Message (optional)"
                value={requestMessage}
                onChange={(event) => {
                  setRequestMessage(event.target.value);
                  setRequestFieldErrors((previous) => ({ ...previous, message: undefined }));
                  setRequestFormError('');
                }}
                onBlur={handleRequestMessageBlur}
                error={requestFieldErrors.message}
                helperText={`${requestMessage.length}/2000 characters`}
                rows={4}
                maxLength={2000}
                placeholder="Introduce yourself and explain why you'd like to connect."
                fullWidth
                disabled={isSending}
              />
              <div className="flex justify-end gap-2 border-t border-gray-200 pt-4">
                <Button
                  type="button"
                  variant="outline"
                  onClick={closeRequestModal}
                  disabled={isSending}
                >
                  Cancel
                </Button>
                <Button type="submit" isLoading={isSending} leftIcon={<Send size={16} />}>
                  Send request
                </Button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
