import React, { useEffect, useState } from 'react';
import { AlertCircle, ChevronLeft, ChevronRight, Filter, MapPin, RefreshCw, Search } from 'lucide-react';
import { Input } from '../../components/ui/Input';
import { Card, CardHeader, CardBody } from '../../components/ui/Card';
import { Button } from '../../components/ui/Button';
import { EntrepreneurCard } from '../../components/entrepreneur/EntrepreneurCard';
import { usersApi } from '../../api/users';
import { normalizeUser } from '../../utils/apiModels';

const emptyMeta = { currentPage: 1, lastPage: 1, total: 0, perPage: 12 };

const fundingRanges = [
  { label: '< $500K', value: 'under_500k' },
  { label: '$500K - $1M', value: '500k_1m' },
  { label: '$1M - $5M', value: '1m_5m' },
  { label: '> $5M', value: 'over_5m' },
];

export const EntrepreneursPage = () => {
  const [searchQuery, setSearchQuery] = useState('');
  const [debouncedSearch, setDebouncedSearch] = useState('');
  const [selectedIndustries, setSelectedIndustries] = useState([]);
  const [selectedFundingRange, setSelectedFundingRange] = useState([]);
  const [selectedLocation, setSelectedLocation] = useState('');
  const [entrepreneurs, setEntrepreneurs] = useState([]);
  const [filterOptions, setFilterOptions] = useState({ industries: [], locations: [] });
  const [meta, setMeta] = useState(emptyMeta);
  const [page, setPage] = useState(1);
  const [reloadKey, setReloadKey] = useState(0);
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
          fundingRange: selectedFundingRange,
          location: selectedLocation,
          page,
          per_page: 12,
        });

        if (!isActive) return;

        setEntrepreneurs((result.data || []).map(normalizeUser));
        setMeta(result.meta?.pagination ?? emptyMeta);
        if (result.meta?.filters) {
          setFilterOptions((previous) => ({ ...previous, ...result.meta.filters }));
        }
      } catch (requestError) {
        if (!isActive) return;
        setEntrepreneurs([]);
        setError(requestError.message || 'Unable to load startups.');
      } finally {
        if (isActive) setIsLoading(false);
      }
    };

    loadEntrepreneurs();

    return () => {
      isActive = false;
    };
  }, [debouncedSearch, selectedIndustries, selectedFundingRange, selectedLocation, page, reloadKey]);

  const toggleIndustry = (industry) => {
    setPage(1);
    setSelectedIndustries((previous) =>
      previous.includes(industry) ? previous.filter((item) => item !== industry) : [...previous, industry]
    );
  };

  const toggleFundingRange = (range) => {
    setPage(1);
    setSelectedFundingRange((previous) =>
      previous.includes(range) ? previous.filter((item) => item !== range) : [...previous, range]
    );
  };

  const toggleLocation = (location) => {
    setPage(1);
    setSelectedLocation((previous) => (previous === location ? '' : location));
  };

  return (
    <div className="space-y-6 animate-fade-in">
      <div>
        <h1 className="text-2xl font-bold text-gray-900">Find Startups</h1>
        <p className="text-gray-600">Discover promising startups looking for investment</p>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-4 gap-6">
        {/* Filters sidebar */}
        <div className="space-y-6">
          <Card>
            <CardHeader>
              <h2 className="text-lg font-medium text-gray-900">Filters</h2>
            </CardHeader>
            <CardBody className="space-y-6">
              <div>
                <h3 className="text-sm font-medium text-gray-900 mb-2">Industry</h3>
                <div className="space-y-2">
                  {filterOptions.industries.map((industry) => (
                    <button
                      key={industry}
                      onClick={() => toggleIndustry(industry)}
                      className={`block w-full text-left px-3 py-2 rounded-md text-sm transition-colors ${
                        selectedIndustries.includes(industry)
                          ? 'bg-primary-50 text-primary-700'
                          : 'text-gray-700 hover:bg-gray-50'
                      }`}
                    >
                      {industry}
                    </button>
                  ))}
                </div>
              </div>

              <div>
                <h3 className="text-sm font-medium text-gray-900 mb-2">Funding Range</h3>
                <div className="space-y-2">
                  {fundingRanges.map((range) => (
                    <button
                      key={range.value}
                      onClick={() => toggleFundingRange(range.value)}
                      className={`block w-full text-left px-3 py-2 rounded-md text-sm transition-colors ${
                        selectedFundingRange.includes(range.value)
                          ? 'bg-primary-50 text-primary-700'
                          : 'text-gray-700 hover:bg-gray-50'
                      }`}
                    >
                      {range.label}
                    </button>
                  ))}
                </div>
              </div>

              <div>
                <h3 className="text-sm font-medium text-gray-900 mb-2">Location</h3>
                <div className="space-y-2">
                  {filterOptions.locations.map((location) => (
                    <button
                      key={location}
                      onClick={() => toggleLocation(location)}
                      className={`flex items-center w-full text-left px-3 py-2 rounded-md text-sm transition-colors ${
                        selectedLocation === location
                          ? 'bg-primary-50 text-primary-700'
                          : 'text-gray-700 hover:bg-gray-50'
                      }`}
                    >
                      <MapPin size={16} className="mr-2" />
                      {location}
                    </button>
                  ))}
                </div>
              </div>
            </CardBody>
          </Card>
        </div>

        {/* Main content */}
        <div className="lg:col-span-3 space-y-6">
          <div className="flex items-center gap-4">
            <Input
              placeholder="Search startups by name, industry, or keywords..."
              value={searchQuery}
              onChange={(event) => {
                setPage(1);
                setSearchQuery(event.target.value);
              }}
              startAdornment={<Search size={18} />}
              fullWidth
            />
            <div className="flex items-center gap-2 flex-shrink-0">
              <Filter size={18} className="text-gray-500" />
              <span className="text-sm text-gray-600">{meta.total} results</span>
            </div>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
            {isLoading ? (
              <div className="col-span-2 text-center py-12 text-gray-500">Loading startups…</div>
            ) : error ? (
              <div className="col-span-2 text-center py-12">
                <AlertCircle size={28} className="mx-auto text-red-500 mb-3" />
                <p className="text-gray-700">{error}</p>
                <Button
                  variant="outline"
                  className="mt-4"
                  leftIcon={<RefreshCw size={16} />}
                  onClick={() => setReloadKey((value) => value + 1)}
                >
                  Try again
                </Button>
              </div>
            ) : entrepreneurs.length > 0 ? (
              entrepreneurs.map((entrepreneur) => (
                <EntrepreneurCard key={entrepreneur.id} entrepreneur={entrepreneur} />
              ))
            ) : (
              <div className="col-span-2 text-center py-12 text-gray-500">
                No startups match your filters.
              </div>
            )}
          </div>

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
      </div>
    </div>
  );
};
