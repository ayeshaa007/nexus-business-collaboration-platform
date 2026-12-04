import React, { useCallback, useEffect, useMemo, useState } from 'react';
import {
  Activity,
  AlertCircle,
  CheckCircle2,
  Download,
  FileText,
  Loader2,
  RefreshCw,
  Search,
  Share2,
  Trash2,
  Upload,
  Users,
} from 'lucide-react';
import { Card, CardBody, CardHeader } from '../../components/ui/Card';
import { Button } from '../../components/ui/Button';
import { Badge } from '../../components/ui/Badge';
import { DocumentUploadModal } from '../../components/documents/DocumentUploadModal';
import { ShareDocumentModal } from '../../components/documents/ShareDocumentModal';
import { DocumentActivityModal } from '../../components/documents/DocumentActivityModal';
import { documentsApi } from '../../api/documents';
import { usersApi } from '../../api/users';
import { normalizeDocument, normalizeUser } from '../../utils/apiModels';
import {
  documentCategories,
  documentErrorMessage,
  documentScopes,
  documentTypeLabel,
  downloadBlob,
  formatDocumentDate,
  formatFileSize,
} from '../../utils/documents';

const defaultMeta = { currentPage: 1, lastPage: 1, total: 0 };

export const DocumentsPage = () => {
  const [documents, setDocuments] = useState([]);
  const [meta, setMeta] = useState(defaultMeta);
  const [owners, setOwners] = useState([]);
  const [filters, setFilters] = useState({ scope: 'all', category: '', owner: '' });
  const [searchInput, setSearchInput] = useState('');
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');
  const [busyId, setBusyId] = useState(null);
  const [uploadOpen, setUploadOpen] = useState(false);
  const [shareDocument, setShareDocument] = useState(null);
  const [activityDocument, setActivityDocument] = useState(null);

  useEffect(() => {
    const handle = window.setTimeout(() => {
      setSearch(searchInput.trim());
      setPage(1);
    }, 350);

    return () => window.clearTimeout(handle);
  }, [searchInput]);

  useEffect(() => {
    let isActive = true;

    usersApi
      .discover({ per_page: 50 })
      .then((response) => {
        if (isActive) {
          setOwners((response.data || []).map(normalizeUser).filter(Boolean));
        }
      })
      .catch(() => {
        // The owner filter is optional; a failure here should not block the page.
      });

    return () => {
      isActive = false;
    };
  }, []);

  const loadDocuments = useCallback(async () => {
    setIsLoading(true);
    setError('');

    try {
      const response = await documentsApi.list({
        scope: filters.scope,
        category: filters.category,
        owner: filters.owner,
        search,
        page,
        per_page: 10,
      });

      setDocuments((response.data || []).map(normalizeDocument).filter(Boolean));
      setMeta(response.meta?.pagination || defaultMeta);
    } catch (loadError) {
      setDocuments([]);
      setMeta(defaultMeta);
      setError(documentErrorMessage(loadError));
    } finally {
      setIsLoading(false);
    }
  }, [filters.scope, filters.category, filters.owner, search, page]);

  useEffect(() => {
    loadDocuments();
  }, [loadDocuments]);

  const refresh = useCallback(() => {
    setSuccess('');
    setActionError('');
    loadDocuments();
  }, [loadDocuments]);

  const updateFilter = (key, value) => {
    setFilters((previous) => ({ ...previous, [key]: value }));
    setPage(1);
  };

  const handleUploaded = () => {
    setSuccess('Document uploaded successfully.');
    setActionError('');
    setPage(1);
    loadDocuments();
  };

  const handleDownload = async (doc) => {
    if (!doc.isOwner && doc.permission !== 'download') {
      setActionError('You only have view permission for this document.');
      return;
    }

    setBusyId(doc.id);
    setActionError('');
    setSuccess('');

    try {
      const file = await documentsApi.download(doc.id);
      downloadBlob(file, doc.name);
      setSuccess(`Downloaded “${doc.name}”.`);
    } catch (downloadError) {
      setActionError(documentErrorMessage(downloadError));
    } finally {
      setBusyId(null);
    }
  };

  const handleDelete = async (doc) => {
    if (!doc.isOwner) return;

    const confirmed = window.confirm(
      `Delete “${doc.name}”? It will no longer be visible to you or anyone it was shared with.`,
    );

    if (!confirmed) return;

    setBusyId(doc.id);
    setActionError('');
    setSuccess('');

    try {
      await documentsApi.remove(doc.id);
      setSuccess(`“${doc.name}” was deleted.`);
      if (documents.length === 1 && page > 1) {
        setPage((value) => value - 1);
      } else {
        loadDocuments();
      }
    } catch (deleteError) {
      setActionError(documentErrorMessage(deleteError));
    } finally {
      setBusyId(null);
    }
  };

  const scopeCounts = useMemo(
    () => ({
      all: filters.scope === 'all' ? meta.total : undefined,
    }),
    [filters.scope, meta.total],
  );

  return (
    <div className="space-y-6 animate-fade-in">
      <div className="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Documents</h1>
          <p className="text-gray-600">Securely store and share your important files</p>
        </div>
        <Button leftIcon={<Upload size={18} />} onClick={() => setUploadOpen(true)}>
          Upload Document
        </Button>
      </div>

      {success && (
        <div className="flex items-start gap-2 rounded-lg bg-success-50 border border-success-500/40 p-3 text-sm text-success-700">
          <CheckCircle2 size={16} className="mt-0.5 flex-shrink-0" />
          <span>{success}</span>
        </div>
      )}

      {actionError && (
        <div className="flex items-start gap-2 rounded-lg bg-error-50 border border-error-500/40 p-3 text-sm text-error-700">
          <AlertCircle size={16} className="mt-0.5 flex-shrink-0" />
          <span>{actionError}</span>
        </div>
      )}

      <div className="grid grid-cols-1 lg:grid-cols-4 gap-6">
        <Card className="lg:col-span-1">
          <CardHeader>
            <h2 className="text-lg font-medium text-gray-900">Library</h2>
          </CardHeader>
          <CardBody className="space-y-4">
            <div className="space-y-2">
              <div className="flex justify-between text-sm">
                <span className="text-gray-600">Documents</span>
                <span className="font-medium text-gray-900">{meta.total ?? 0}</span>
              </div>
              <div className="flex justify-between text-sm">
                <span className="text-gray-600">Private storage</span>
                <span className="font-medium text-gray-900">Laravel disk</span>
              </div>
              <p className="text-xs text-gray-500 pt-1">
                Files are stored privately. Downloads always require an authorized session.
              </p>
            </div>

            <div className="pt-4 border-t border-gray-200">
              <h3 className="text-sm font-medium text-gray-900 mb-2">Quick Access</h3>
              <div className="space-y-1">
                {documentScopes.map((scope) => (
                  <button
                    key={scope.value}
                    type="button"
                    onClick={() => updateFilter('scope', scope.value)}
                    className={`w-full text-left px-3 py-2 text-sm rounded-md transition-colors ${
                      filters.scope === scope.value
                        ? 'bg-primary-50 text-primary-700 font-medium'
                        : 'text-gray-700 hover:bg-gray-50'
                    }`}
                  >
                    {scope.label}
                    {scope.value === 'all' && scopeCounts.all !== undefined ? (
                      <span className="text-xs text-gray-400 ml-1">({scopeCounts.all})</span>
                    ) : null}
                  </button>
                ))}
              </div>
            </div>
          </CardBody>
        </Card>

        <div className="lg:col-span-3">
          <Card>
            <CardHeader className="space-y-3">
              <div className="flex flex-wrap justify-between items-center gap-2">
                <h2 className="text-lg font-medium text-gray-900">
                  {documentScopes.find((scope) => scope.value === filters.scope)?.label || 'All Documents'}
                </h2>
                <Button
                  variant="outline"
                  size="sm"
                  leftIcon={<RefreshCw size={14} />}
                  onClick={refresh}
                  disabled={isLoading}
                >
                  Refresh
                </Button>
              </div>

              <div className="grid grid-cols-1 sm:grid-cols-3 gap-2">
                <div className="relative">
                  <Search
                    size={16}
                    className="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400"
                  />
                  <input
                    type="search"
                    value={searchInput}
                    onChange={(event) => setSearchInput(event.target.value)}
                    placeholder="Search documents"
                    className="w-full border border-gray-300 rounded-lg pl-9 pr-3 py-2 text-sm focus:outline-none focus:border-primary-500"
                  />
                </div>

                <select
                  value={filters.category}
                  onChange={(event) => updateFilter('category', event.target.value)}
                  className="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-primary-500"
                >
                  <option value="">All categories</option>
                  {documentCategories.map((category) => (
                    <option key={category.value} value={category.value}>
                      {category.label}
                    </option>
                  ))}
                </select>

                <select
                  value={filters.owner}
                  onChange={(event) => updateFilter('owner', event.target.value)}
                  className="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-primary-500"
                >
                  <option value="">Any owner</option>
                  {owners.map((owner) => (
                    <option key={owner.id} value={owner.id}>
                      {owner.name}
                    </option>
                  ))}
                </select>
              </div>
            </CardHeader>

            <CardBody>
              {isLoading ? (
                <div className="flex flex-col items-center justify-center py-12 text-gray-500">
                  <Loader2 size={28} className="animate-spin text-primary-600" />
                  <p className="text-sm mt-3">Loading documents…</p>
                </div>
              ) : error ? (
                <div className="flex flex-col items-center justify-center py-12 text-center">
                  <div className="bg-error-50 p-4 rounded-full mb-3">
                    <AlertCircle size={26} className="text-error-500" />
                  </div>
                  <h3 className="text-base font-medium text-gray-900">Unable to load documents</h3>
                  <p className="text-sm text-gray-600 mt-1 max-w-sm">{error}</p>
                  <Button
                    variant="outline"
                    size="sm"
                    className="mt-4"
                    leftIcon={<RefreshCw size={14} />}
                    onClick={refresh}
                  >
                    Try again
                  </Button>
                </div>
              ) : documents.length === 0 ? (
                <div className="flex flex-col items-center justify-center py-12 text-center">
                  <div className="bg-gray-100 p-4 rounded-full mb-3">
                    <FileText size={26} className="text-gray-400" />
                  </div>
                  <h3 className="text-base font-medium text-gray-900">No documents found</h3>
                  <p className="text-sm text-gray-600 mt-1 max-w-sm">
                    {search || filters.category || filters.owner || filters.scope !== 'all'
                      ? 'Try changing your filters, or upload a new document.'
                      : 'Upload your first document to get started.'}
                  </p>
                  <Button
                    size="sm"
                    className="mt-4"
                    leftIcon={<Upload size={14} />}
                    onClick={() => setUploadOpen(true)}
                  >
                    Upload Document
                  </Button>
                </div>
              ) : (
                <div className="space-y-2">
                  {documents.map((doc) => {
                    const canDownload = doc.isOwner || doc.permission === 'download';
                    const isBusy = busyId === doc.id;

                    return (
                      <div
                        key={doc.id}
                        className="flex flex-col sm:flex-row sm:items-center gap-3 p-4 border border-gray-100 hover:bg-gray-50 rounded-lg transition-colors duration-200"
                      >
                        <div className="p-2 bg-primary-50 rounded-lg flex-shrink-0 self-start sm:self-center">
                          <FileText size={24} className="text-primary-600" />
                        </div>

                        <div className="flex-1 min-w-0">
                          <div className="flex flex-wrap items-center gap-2">
                            <h3 className="text-sm font-medium text-gray-900 truncate">
                              {doc.name}
                            </h3>
                            <Badge variant="gray" size="sm">
                              {doc.categoryLabel}
                            </Badge>
                            {doc.isOwner && doc.activeShareCount > 0 && (
                              <Badge variant="secondary" size="sm">
                                Shared ({doc.activeShareCount})
                              </Badge>
                            )}
                            {doc.sharedWithMe && (
                              <Badge variant="primary" size="sm">
                                Shared with me
                              </Badge>
                            )}
                          </div>
                          <div className="flex flex-wrap items-center gap-x-4 gap-y-1 mt-1 text-sm text-gray-500">
                            <span>{documentTypeLabel(doc)}</span>
                            <span>{formatFileSize(doc.size)}</span>
                            <span>Uploaded {formatDocumentDate(doc.createdAt)}</span>
                            <span className="inline-flex items-center gap-1">
                              <Users size={12} />
                              {doc.owner?.name || 'Unknown owner'}
                            </span>
                          </div>
                        </div>

                        <div className="flex items-center gap-1 ml-0 sm:ml-4 self-end sm:self-center">
                          <Button
                            variant="ghost"
                            size="sm"
                            className="p-2"
                            aria-label={`Download ${doc.name}`}
                            title={canDownload ? 'Download' : 'View-only access'}
                            disabled={isBusy || !canDownload}
                            onClick={() => handleDownload(doc)}
                          >
                            {isBusy ? (
                              <Loader2 size={18} className="animate-spin" />
                            ) : (
                              <Download size={18} />
                            )}
                          </Button>
                          {doc.isOwner && (
                            <Button
                              variant="ghost"
                              size="sm"
                              className="p-2"
                              aria-label={`Share ${doc.name}`}
                              title="Share"
                              onClick={() => setShareDocument(doc)}
                            >
                              <Share2 size={18} />
                            </Button>
                          )}
                          <Button
                            variant="ghost"
                            size="sm"
                            className="p-2"
                            aria-label={`Activity for ${doc.name}`}
                            title="Activity"
                            onClick={() => setActivityDocument(doc)}
                          >
                            <Activity size={18} />
                          </Button>
                          {doc.isOwner && (
                            <Button
                              variant="ghost"
                              size="sm"
                              className="p-2 text-error-600 hover:text-error-700"
                              aria-label={`Delete ${doc.name}`}
                              title="Delete"
                              disabled={isBusy}
                              onClick={() => handleDelete(doc)}
                            >
                              <Trash2 size={18} />
                            </Button>
                          )}
                        </div>
                      </div>
                    );
                  })}
                </div>
              )}

              {!isLoading && !error && meta.lastPage > 1 && (
                <div className="flex items-center justify-between border-t border-gray-200 pt-4 mt-4">
                  <Button
                    variant="outline"
                    size="sm"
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
                    disabled={meta.currentPage >= meta.lastPage}
                    onClick={() => setPage((value) => Math.min(meta.lastPage, value + 1))}
                  >
                    Next
                  </Button>
                </div>
              )}
            </CardBody>
          </Card>
        </div>
      </div>

      <DocumentUploadModal
        isOpen={uploadOpen}
        onClose={() => setUploadOpen(false)}
        onUploaded={handleUploaded}
      />

      <ShareDocumentModal
        isOpen={Boolean(shareDocument)}
        document={shareDocument}
        onClose={() => setShareDocument(null)}
        onChanged={loadDocuments}
      />

      <DocumentActivityModal
        isOpen={Boolean(activityDocument)}
        document={activityDocument}
        onClose={() => setActivityDocument(null)}
      />
    </div>
  );
};
