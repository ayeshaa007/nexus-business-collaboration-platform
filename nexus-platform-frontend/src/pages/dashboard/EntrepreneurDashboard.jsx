import React, { useCallback, useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Users, Bell, Calendar, TrendingUp, AlertCircle, PlusCircle } from 'lucide-react';
import toast from 'react-hot-toast';
import { Button } from '../../components/ui/Button';
import { Card, CardBody, CardHeader } from '../../components/ui/Card';
import { Badge } from '../../components/ui/Badge';
import { CollaborationRequestCard } from '../../components/collaboration/CollaborationRequestCard';
import { InvestorCard } from '../../components/investor/InvestorCard';
import { UpcomingMeetingsCard } from '../../components/meetings/UpcomingMeetingsCard';
import { useAuth } from '../../context/AuthContext';
import { collaborationApi } from '../../api/collaboration';
import { usersApi } from '../../api/users';
import { normalizeCollaborationRequest, normalizeUser } from '../../utils/apiModels';

export const EntrepreneurDashboard = () => {
  const { user } = useAuth();
  const [collaborationRequests, setCollaborationRequests] = useState([]);
  const [recommendedInvestors, setRecommendedInvestors] = useState([]);
  const [upcomingMeetingCount, setUpcomingMeetingCount] = useState(0);
  const [isLoadingRequests, setIsLoadingRequests] = useState(true);
  const [isLoadingInvestors, setIsLoadingInvestors] = useState(true);
  const [requestsError, setRequestsError] = useState('');

  const loadRequests = useCallback(async () => {
    if (!user) return;

    setIsLoadingRequests(true);
    setRequestsError('');

    try {
      const result = await collaborationApi.list({ type: 'incoming', per_page: 20 });
      setCollaborationRequests(
        (result.data || []).map((request) => normalizeCollaborationRequest(request, user.id))
      );
    } catch (error) {
      setRequestsError(error.message || 'Unable to load collaboration requests.');
    } finally {
      setIsLoadingRequests(false);
    }
  }, [user]);

  useEffect(() => {
    if (user) {
      loadRequests();
    }
  }, [user, loadRequests]);

  useEffect(() => {
    let isActive = true;

    const loadInvestors = async () => {
      setIsLoadingInvestors(true);

      try {
        const result = await usersApi.discover({ role: 'investor', per_page: 3 });
        if (isActive) {
          setRecommendedInvestors((result.data || []).map(normalizeUser));
        }
      } catch {
        if (isActive) setRecommendedInvestors([]);
      } finally {
        if (isActive) setIsLoadingInvestors(false);
      }
    };

    if (user) {
      loadInvestors();
    }

    return () => {
      isActive = false;
    };
  }, [user]);

  const handleRequestStatusUpdate = async (requestId, status) => {
    await collaborationApi.updateStatus(requestId, status);
    toast.success(`Collaboration request ${status}.`);
    await loadRequests();
  };

  if (!user) return null;

  const pendingRequests = collaborationRequests.filter((request) => request.status === 'pending');

  return (
    <div className="space-y-6 animate-fade-in">
      <div className="flex justify-between items-center">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Welcome, {user.name}</h1>
          <p className="text-gray-600">Here's what's happening with your startup today</p>
        </div>
        <Link to="/investors">
          <Button leftIcon={<PlusCircle size={18} />}>Find Investors</Button>
        </Link>
      </div>

      {/* Summary cards */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <Card className="bg-primary-50 border border-primary-100">
          <CardBody>
            <div className="flex items-center">
              <div className="p-3 bg-primary-100 rounded-full mr-4">
                <Bell size={20} className="text-primary-700" />
              </div>
              <div>
                <p className="text-sm font-medium text-primary-700">Pending Requests</p>
                <h3 className="text-xl font-semibold text-primary-900">{pendingRequests.length}</h3>
              </div>
            </div>
          </CardBody>
        </Card>

        <Card className="bg-secondary-50 border border-secondary-100">
          <CardBody>
            <div className="flex items-center">
              <div className="p-3 bg-secondary-100 rounded-full mr-4">
                <Users size={20} className="text-secondary-700" />
              </div>
              <div>
                <p className="text-sm font-medium text-secondary-700">Total Connections</p>
                <h3 className="text-xl font-semibold text-secondary-900">
                  {collaborationRequests.filter((request) => request.status === 'accepted').length}
                </h3>
              </div>
            </div>
          </CardBody>
        </Card>

        <Card className="bg-accent-50 border border-accent-100">
          <CardBody>
            <div className="flex items-center">
              <div className="p-3 bg-accent-100 rounded-full mr-4">
                <Calendar size={20} className="text-accent-700" />
              </div>
              <div>
                <p className="text-sm font-medium text-accent-700">Upcoming Meetings</p>
                <h3 className="text-xl font-semibold text-accent-900">{upcomingMeetingCount}</h3>
              </div>
            </div>
          </CardBody>
        </Card>

        <Card className="bg-success-50 border border-success-100">
          <CardBody>
            <div className="flex items-center">
              <div className="p-3 bg-green-100 rounded-full mr-4">
                <TrendingUp size={20} className="text-success-700" />
              </div>
              <div>
                <p className="text-sm font-medium text-success-700">Profile Views</p>
                <h3 className="text-xl font-semibold text-success-900">24</h3>
              </div>
            </div>
          </CardBody>
        </Card>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {/* Collaboration requests */}
        <div className="lg:col-span-2 space-y-4">
          <Card>
            <CardHeader className="flex justify-between items-center">
              <h2 className="text-lg font-medium text-gray-900">Collaboration Requests</h2>
              <Badge variant="primary">{pendingRequests.length} pending</Badge>
            </CardHeader>
            <CardBody>
              {isLoadingRequests ? (
                <div className="text-center py-8 text-gray-500">Loading requests…</div>
              ) : requestsError ? (
                <div className="text-center py-8">
                  <AlertCircle size={24} className="mx-auto text-red-500 mb-2" />
                  <p className="text-gray-600">{requestsError}</p>
                  <Button variant="outline" className="mt-3" onClick={loadRequests}>
                    Try again
                  </Button>
                </div>
              ) : collaborationRequests.length > 0 ? (
                <div className="space-y-4">
                  {collaborationRequests.map((request) => (
                    <CollaborationRequestCard
                      key={request.id}
                      request={request}
                      onStatusUpdate={handleRequestStatusUpdate}
                    />
                  ))}
                </div>
              ) : (
                <div className="text-center py-8">
                  <div className="inline-flex items-center justify-center w-16 h-16 rounded-full bg-gray-100 mb-4">
                    <AlertCircle size={24} className="text-gray-500" />
                  </div>
                  <p className="text-gray-600">No collaboration requests yet</p>
                  <p className="text-sm text-gray-500 mt-1">
                    When investors are interested in your startup, their requests will appear here
                  </p>
                </div>
              )}
            </CardBody>
          </Card>
        </div>

        {/* Recommended investors */}
        <div className="space-y-4">
          <UpcomingMeetingsCard onCount={setUpcomingMeetingCount} />
          <Card>
            <CardHeader className="flex justify-between items-center">
              <h2 className="text-lg font-medium text-gray-900">Recommended Investors</h2>
              <Link
                to="/investors"
                className="text-sm font-medium text-primary-600 hover:text-primary-500"
              >
                View all
              </Link>
            </CardHeader>
            <CardBody className="space-y-4">
              {isLoadingInvestors ? (
                <p className="text-sm text-gray-500">Loading investors…</p>
              ) : recommendedInvestors.length > 0 ? (
                recommendedInvestors.map((investor) => (
                  <InvestorCard key={investor.id} investor={investor} showActions={false} />
                ))
              ) : (
                <p className="text-sm text-gray-500">No investor recommendations yet.</p>
              )}
            </CardBody>
          </Card>
        </div>
      </div>
    </div>
  );
};
