import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { Users, PieChart, Filter, Search, PlusCircle, AlertCircle, Calendar } from 'lucide-react';
import { Button } from '../../components/ui/Button';
import { Card, CardBody, CardHeader } from '../../components/ui/Card';
import { Input } from '../../components/ui/Input';
import { Badge } from '../../components/ui/Badge';
import { EntrepreneurCard } from '../../components/entrepreneur/EntrepreneurCard';
import { UpcomingMeetingsCard } from '../../components/meetings/UpcomingMeetingsCard';
import { useAuth } from '../../context/AuthContext';
import { collaborationApi } from '../../api/collaboration';
import { usersApi } from '../../api/users';
import { normalizeUser } from '../../utils/apiModels';

export const InvestorDashboard = () => {
  const { user } = useAuth();
  const [searchQuery, setSearchQuery] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [selectedIndustries, setSelectedIndustries] = useState([]);
  const [entrepreneurs, setEntrepreneurs] = useState([]);
  const [industries, setIndustries] = useState([]);
  const [totalStartups, setTotalStartups] = useState(0);
  const [sentRequests, setSentRequests] = useState([]);
  const [upcomingMeetingCount, setUpcomingMeetingCount] = useState(0);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    const timer = setTimeout(() => setDebouncedSearch(searchQuery.trim()), 350);
    return () => clearTimeout(timer);
  }, [searchQuery]);

  useEffect(() => {
    let isActive = true;

    const loadEntrepreneurs = async () => {
      setIsLoading(true);
      setError('');

      try {
        const result = await usersApi.discover({
          role: 'entrepreneur',
          search: debouncedSearch,
          industry: selectedIndustries,
          per_page: 6,
        });

        if (!isActive) return;

        setEntrepreneurs((result.data || []).map(normalizeUser));
        setTotalStartups(result.meta?.pagination?.total ?? 0);
        if (result.meta?.filters?.industries) {
          setIndustries(result.meta.filters.industries);
        }
      } catch (requestError) {
        if (!isActive) return;
        setEntrepreneurs([]);
        setError(requestError.message || 'Unable to load startups.');
      } finally {
        if (isActive) setIsLoading(false);
      }
    };

    if (user) {
      loadEntrepreneurs();
    }

    return () => {
      isActive = false;
    };
  }, [user, debouncedSearch, selectedIndustries]);

  useEffect(() => {
    let isActive = true;

    const loadSentRequests = async () => {
      if (!user) return;

      try {
        const result = await collaborationApi.list({ type: 'outgoing', per_page: 50 });
        if (isActive) setSentRequests(result.data || []);
      } catch {
        if (isActive) setSentRequests([]);
      }
    };

    loadSentRequests();

    return () => {
      isActive = false;
    };
  }, [user]);

  const toggleIndustry = (industry) => {
    setSelectedIndustries((previous) =>
      previous.includes(industry) ? previous.filter((item) => item !== industry) : [...previous, industry]
    );
  };

  if (!user) return null;

  return (
    <div className="space-y-6 animate-fade-in">
      <div className="flex flex-col sm:flex-row justify-between sm:items-center gap-4">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Discover Startups</h1>
          <p className="text-gray-600">Find and connect with promising entrepreneurs</p>
        </div>
        <Link to="/entrepreneurs">
          <Button leftIcon={<PlusCircle size={18} />}>View All Startups</Button>
        </Link>
      </div>

      {/* Filters and search */}
      <div className="flex flex-col md:flex-row gap-4">
        <div className="w-full md:w-2/3">
          <Input
            placeholder="Search startups, industries, or keywords..."
            value={searchQuery}
            onChange={(event) => setSearchQuery(event.target.value)}
            fullWidth
            startAdornment={<Search size={18} />}
          />
        </div>
        <div className="w-full md:w-1/3">
          <div className="flex items-center space-x-2">
            <Filter size={18} className="text-gray-500" />
            <span className="text-sm font-medium text-gray-700">Filter by:</span>
            <div className="flex flex-wrap gap-2">
              {industries.map((industry) => (
                <Badge
                  key={industry}
                  variant={selectedIndustries.includes(industry) ? 'primary' : 'gray'}
                  className="cursor-pointer"
                  onClick={() => toggleIndustry(industry)}
                >
                  {industry}
                </Badge>
              ))}
            </div>
          </div>
        </div>
      </div>

      {/* Stats summary */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <Card className="bg-primary-50 border border-primary-100">
          <CardBody>
            <div className="flex items-center">
              <div className="p-3 bg-primary-100 rounded-full mr-4">
                <Users size={20} className="text-primary-700" />
              </div>
              <div>
                <p className="text-sm font-medium text-primary-700">Total Startups</p>
                <h3 className="text-xl font-semibold text-primary-900">{totalStartups}</h3>
              </div>
            </div>
          </CardBody>
        </Card>

        <Card className="bg-secondary-50 border border-secondary-100">
          <CardBody>
            <div className="flex items-center">
              <div className="p-3 bg-secondary-100 rounded-full mr-4">
                <PieChart size={20} className="text-secondary-700" />
              </div>
              <div>
                <p className="text-sm font-medium text-secondary-700">Industries</p>
                <h3 className="text-xl font-semibold text-secondary-900">{industries.length}</h3>
              </div>
            </div>
          </CardBody>
        </Card>

        <Card className="bg-accent-50 border border-accent-100">
          <CardBody>
            <div className="flex items-center">
              <div className="p-3 bg-accent-100 rounded-full mr-4">
                <Users size={20} className="text-accent-700" />
              </div>
              <div>
                <p className="text-sm font-medium text-accent-700">Your Connections</p>
                <h3 className="text-xl font-semibold text-accent-900">
                  {sentRequests.filter((request) => request.status === 'accepted').length}
                </h3>
              </div>
            </div>
          </CardBody>
        </Card>

        <Card className="bg-success-50 border border-success-100">
          <CardBody>
            <div className="flex items-center">
              <div className="p-3 bg-green-100 rounded-full mr-4">
                <Calendar size={20} className="text-success-700" />
              </div>
              <div>
                <p className="text-sm font-medium text-success-700">Upcoming Meetings</p>
                <h3 className="text-xl font-semibold text-success-900">{upcomingMeetingCount}</h3>
              </div>
            </div>
          </CardBody>
        </Card>
      </div>

      <UpcomingMeetingsCard onCount={setUpcomingMeetingCount} />

      {/* Entrepreneurs grid */}
      <Card>
        <CardHeader>
          <h2 className="text-lg font-medium text-gray-900">Featured Startups</h2>
        </CardHeader>
        <CardBody>
          {isLoading ? (
            <div className="text-center py-8 text-gray-500">Loading startups…</div>
          ) : error ? (
            <div className="text-center py-8">
              <AlertCircle size={24} className="mx-auto text-red-500 mb-2" />
              <p className="text-gray-600">{error}</p>
            </div>
          ) : entrepreneurs.length > 0 ? (
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
              {entrepreneurs.map((entrepreneur) => (
                <EntrepreneurCard key={entrepreneur.id} entrepreneur={entrepreneur} />
              ))}
            </div>
          ) : (
            <div className="text-center py-8">
              <p className="text-gray-600">No startups match your filters</p>
              <Button
                variant="outline"
                className="mt-2"
                onClick={() => {
                  setSearchQuery('');
                  setSelectedIndustries([]);
                }}
              >
                Clear filters
              </Button>
            </div>
          )}
        </CardBody>
      </Card>
    </div>
  );
};
