import React, { useCallback, useEffect, useState } from 'react';
import { Activity, AlertCircle, ChevronLeft, ChevronRight, Loader2, X } from 'lucide-react';
import { Button } from '../ui/Button';
import { documentsApi } from '../../api/documents';
import { normalizeDocumentActivity } from '../../utils/apiModels';
import {
  activityLabels,
  documentErrorMessage,
  formatDocumentDateTime,
} from '../../utils/documents';

export const DocumentActivityModal = ({ isOpen, document, onClose }) => {
  const [activities, setActivities] = useState([]);
  const [meta, setMeta] = useState({ currentPage: 1, lastPage: 1 });
  const [page, setPage] = useState(1);
  const [isLoading, setIsLoading] = useState(false);
  const [error, setError] = useState('');

  const load = useCallback(async () => {
    if (!document) return;

    setIsLoading(true);
    setError('');

    try {
      const response = await documentsApi.activity(document.id, { page, per_page: 15 });
      setActivities((response.data || []).map(normalizeDocumentActivity).filter(Boolean));
      setMeta(response.meta?.pagination || { currentPage: 1, lastPage: 1 });
    } catch (loadError) {
      setError(documentErrorMessage(loadError));
    } finally {
      setIsLoading(false);
    }
  }, [document, page]);

  useEffect(() => {
    if (!isOpen) return;
    setPage(1);
  }, [isOpen, document?.id]);

  useEffect(() => {
    if (!isOpen) return;
    load();
  }, [isOpen, load]);

  if (!isOpen || !document) return null;

  return (
    <div className="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
      <div className="bg-white rounded-2xl shadow-2xl w-full max-w-lg max-h-[90vh] flex flex-col">
        <div className="flex items-center justify-between px-5 py-4 border-b border-gray-200">
          <div className="flex items-center gap-2 min-w-0">
            <Activity size={18} className="text-primary-600 flex-shrink-0" />
            <div className="min-w-0">
              <h3 className="text-lg font-semibold text-gray-900">Document Activity</h3>
              <p className="text-xs text-gray-500 truncate">{document.name}</p>
            </div>
          </div>
          <button type="button" onClick={onClose} className="p-1 hover:bg-gray-100 rounded-full">
            <X size={20} />
          </button>
        </div>

        <div className="flex-1 overflow-y-auto p-5">
          {error && (
            <div className="flex items-start gap-2 rounded-lg bg-error-50 border border-error-500/40 p-3 text-sm text-error-700 mb-4">
              <AlertCircle size={16} className="mt-0.5 flex-shrink-0" />
              <span>{error}</span>
            </div>
          )}

          {isLoading ? (
            <div className="flex items-center justify-center gap-2 py-10 text-sm text-gray-500">
              <Loader2 size={18} className="animate-spin" />
              Loading activity…
            </div>
          ) : activities.length === 0 ? (
            <p className="text-sm text-gray-500 text-center py-10">
              No activity has been recorded for this document yet.
            </p>
          ) : (
            <ol className="relative border-l border-gray-200 ml-2 space-y-4">
              {activities.map((activity) => (
                <li key={activity.id} className="ml-4">
                  <span className="absolute -left-1.5 mt-1.5 h-3 w-3 rounded-full border-2 border-white bg-primary-500" />
                  <p className="text-sm font-medium text-gray-900">
                    {activity.actor?.name || 'Someone'}{' '}
                    <span className="font-normal text-gray-600">
                      {activityLabels[activity.action] || activity.action}
                    </span>
                  </p>
                  <p className="text-xs text-gray-500 mt-0.5">
                    {formatDocumentDateTime(activity.createdAt)}
                  </p>
                </li>
              ))}
            </ol>
          )}
        </div>

        <div className="px-5 py-4 border-t border-gray-200 flex items-center justify-between">
          <div className="flex items-center gap-2">
            <Button
              variant="outline"
              size="sm"
              leftIcon={<ChevronLeft size={14} />}
              disabled={isLoading || (meta.currentPage || 1) <= 1}
              onClick={() => setPage((value) => Math.max(1, value - 1))}
            >
              Previous
            </Button>
            <Button
              variant="outline"
              size="sm"
              rightIcon={<ChevronRight size={14} />}
              disabled={isLoading || (meta.currentPage || 1) >= (meta.lastPage || 1)}
              onClick={() => setPage((value) => value + 1)}
            >
              Next
            </Button>
          </div>
          <Button variant="outline" size="sm" onClick={onClose}>
            Close
          </Button>
        </div>
      </div>
    </div>
  );
};
