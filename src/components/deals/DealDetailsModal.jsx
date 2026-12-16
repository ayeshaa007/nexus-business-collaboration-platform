import React, { useCallback, useEffect, useState } from 'react';
import {
  AlertCircle,
  CheckCircle2,
  ChevronLeft,
  ChevronRight,
  Clock,
  Download,
  FileText,
  Link2,
  Loader2,
  Lock,
  Pencil,
  Save,
  Search,
  Unlink,
  Users,
  X,
} from 'lucide-react';
import { Avatar } from '../ui/Avatar';
import { Badge } from '../ui/Badge';
import { Button } from '../ui/Button';
import { Input } from '../ui/Input';
import { Link } from 'react-router-dom';
import { dealsApi } from '../../api/deals';
import { documentsApi } from '../../api/documents';
import { meetingsApi } from '../../api/meetings';
import {
  normalizeDeal,
  normalizeDealActivity,
  normalizeDocument,
  normalizeMeeting,
} from '../../utils/apiModels';
import {
  activityDescription,
  dealAmountLabel,
  dealCurrencyOptions,
  dealErrorMessage,
  dealFieldErrors,
  dealFinancialTermsLocked,
  dealRoleLabel,
  dealStatusLabel,
  dealStatusVariant,
  formatDealDate,
  formatDealDateTime,
  formatDealMoney,
  transitionButtonVariant,
  transitionLabel,
} from '../../utils/deals';
import {
  documentTypeLabel,
  downloadBlob,
  formatFileSize,
} from '../../utils/documents';
import {
  formatViewerDateTime,
  meetingErrorMessage,
  meetingStatusVariant,
  meetingTypeLabel,
  meetingVisualState,
} from '../../utils/meetings';

const emptyMeta = { currentPage: 1, lastPage: 1, total: 0 };

const detailRow = (label, value) => (
  <div className="rounded-lg bg-gray-50 p-3">
    <p className="text-[11px] uppercase tracking-wide text-gray-500">{label}</p>
    <p className="mt-1 text-sm font-medium text-gray-900">{value || '-'}</p>
  </div>
);

const partySummary = (party) => {
  if (!party) return '';

  const profile = party.profile || {};

  return (
    profile.startupName ||
    profile.industry ||
    (profile.investmentInterests || []).slice(0, 2).join(', ') ||
    party.bio ||
    dealRoleLabel(party.role)
  );
};

export const DealDetailsModal = ({ isOpen, dealId, onClose, onChanged }) => {
  const [deal, setDeal] = useState(null);
  const [isLoading, setIsLoading] = useState(false);
  const [error, setError] = useState('');
  const [tab, setTab] = useState('overview');
  const [success, setSuccess] = useState('');
  const [actionError, setActionError] = useState('');
  const [busyAction, setBusyAction] = useState('');

  const [editing, setEditing] = useState(false);
  const [form, setForm] = useState({
    title: '',
    description: '',
    proposedAmount: '',
    currency: 'USD',
    expectedCloseDate: '',
  });
  const [fieldErrors, setFieldErrors] = useState({});
  const [isSaving, setIsSaving] = useState(false);

  const [activities, setActivities] = useState([]);
  const [activityMeta, setActivityMeta] = useState(emptyMeta);
  const [activityPage, setActivityPage] = useState(1);
  const [isLoadingActivity, setIsLoadingActivity] = useState(false);
  const [activityError, setActivityError] = useState('');

  const [documents, setDocuments] = useState([]);
  const [documentMeta, setDocumentMeta] = useState(emptyMeta);
  const [documentPage, setDocumentPage] = useState(1);
  const [isLoadingDocuments, setIsLoadingDocuments] = useState(false);
  const [documentError, setDocumentError] = useState('');

  const [meetings, setMeetings] = useState([]);
  const [meetingMeta, setMeetingMeta] = useState(emptyMeta);
  const [meetingPage, setMeetingPage] = useState(1);
  const [isLoadingMeetings, setIsLoadingMeetings] = useState(false);
  const [meetingError, setMeetingError] = useState('');
  const [linkOpen, setLinkOpen] = useState(false);
  const [linkSearch, setLinkSearch] = useState('');
  const [linkResults, setLinkResults] = useState([]);
  const [isLoadingLinkResults, setIsLoadingLinkResults] = useState(false);
  const [linkError, setLinkError] = useState('');

  const loadDeal = useCallback(async () => {
    if (!dealId) return;

    setIsLoading(true);
    setError('');

    try {
      const response = await dealsApi.show(dealId);
      setDeal(normalizeDeal(response));
    } catch (loadError) {
      setError(dealErrorMessage(loadError));
    } finally {
      setIsLoading(false);
    }
  }, [dealId]);

  const loadActivity = useCallback(async () => {
    if (!dealId) return;

    setIsLoadingActivity(true);
    setActivityError('');

    try {
      const response = await dealsApi.activity(dealId, {
        page: activityPage,
        per_page: 15,
      });

      setActivities((response.data || []).map(normalizeDealActivity).filter(Boolean));
      setActivityMeta(response.meta?.pagination || emptyMeta);
    } catch (loadError) {
      setActivityError(dealErrorMessage(loadError));
    } finally {
      setIsLoadingActivity(false);
    }
  }, [dealId, activityPage]);

  const loadDocuments = useCallback(async () => {
    if (!dealId) return;

    setIsLoadingDocuments(true);
    setDocumentError('');

    try {
      const response = await dealsApi.documents(dealId, {
        page: documentPage,
        per_page: 10,
      });

      setDocuments((response.data || []).map(normalizeDocument).filter(Boolean));
      setDocumentMeta(response.meta?.pagination || emptyMeta);
    } catch (loadError) {
      setDocumentError(dealErrorMessage(loadError));
    } finally {
      setIsLoadingDocuments(false);
    }
  }, [dealId, documentPage]);

  const loadMeetings = useCallback(async () => {
    if (!dealId) return;

    setIsLoadingMeetings(true);
    setMeetingError('');

    try {
      const response = await meetingsApi.list({
        dealId,
        page: meetingPage,
        per_page: 5,
      });

      setMeetings((response.data || []).map(normalizeMeeting).filter(Boolean));
      setMeetingMeta(response.meta?.pagination || emptyMeta);
    } catch (loadError) {
      setMeetingError(meetingErrorMessage(loadError));
    } finally {
      setIsLoadingMeetings(false);
    }
  }, [dealId, meetingPage]);

  useEffect(() => {
    if (!isOpen) return;

    setTab('overview');
    setEditing(false);
    setSuccess('');
    setActionError('');
    setActivityPage(1);
    setDocumentPage(1);
    setMeetingPage(1);
    setActivities([]);
    setDocuments([]);
    setMeetings([]);
    setLinkOpen(false);
    setLinkSearch('');
    setLinkResults([]);
    loadDeal();
  }, [isOpen, dealId, loadDeal]);

  useEffect(() => {
    if (!isOpen || tab !== 'activity') return;
    loadActivity();
  }, [isOpen, tab, loadActivity]);

  useEffect(() => {
    if (!isOpen || tab !== 'documents') return;
    loadDocuments();
  }, [isOpen, tab, loadDocuments]);

  useEffect(() => {
    if (!isOpen || tab !== 'meetings') return;
    loadMeetings();
  }, [isOpen, tab, loadMeetings]);

  useEffect(() => {
    if (!isOpen || !linkOpen) return undefined;

    let isActive = true;
    const handle = window.setTimeout(async () => {
      setIsLoadingLinkResults(true);
      setLinkError('');

      try {
        const response = await documentsApi.list({
          scope: 'all',
          per_page: 20,
          search: linkSearch.trim(),
        });

        if (!isActive) return;

        const linkedIds = new Set(documents.map((document) => document.id));
        setLinkResults(
          (response.data || [])
            .map(normalizeDocument)
            .filter((document) => document && !linkedIds.has(document.id)),
        );
      } catch (loadError) {
        if (isActive) setLinkError(dealErrorMessage(loadError));
      } finally {
        if (isActive) setIsLoadingLinkResults(false);
      }
    }, 300);

    return () => {
      isActive = false;
      window.clearTimeout(handle);
    };
  }, [isOpen, linkOpen, linkSearch, documents]);

  if (!isOpen) return null;

  const financialTermsLocked = dealFinancialTermsLocked(deal);

  const startEditing = () => {
    if (!deal) return;

    setForm({
      title: deal.title || '',
      description: deal.description || '',
      proposedAmount: deal.proposedAmount || '',
      currency: deal.currency || 'USD',
      expectedCloseDate: deal.expectedCloseDate || '',
    });
    setFieldErrors({});
    setEditing(true);
    setSuccess('');
    setActionError('');
  };

  const saveDetails = async (event) => {
    event.preventDefault();
    if (!deal) return;

    setIsSaving(true);
    setFieldErrors({});
    setActionError('');

    try {
      const payload = {
        title: form.title.trim(),
        description: form.description.trim() || null,
        expectedCloseDate: form.expectedCloseDate || null,
      };

      if (!financialTermsLocked) {
        payload.proposedAmount = form.proposedAmount.trim();
        payload.currency = form.currency;
      }

      const response = await dealsApi.update(deal.id, payload);

      setDeal(normalizeDeal(response));
      setEditing(false);
      setSuccess('Deal details updated.');
      setActivityPage(1);
      onChanged?.();
    } catch (saveError) {
      setFieldErrors(dealFieldErrors(saveError));
      setActionError(dealErrorMessage(saveError));
    } finally {
      setIsSaving(false);
    }
  };

  const handleTransition = async (status) => {
    if (!deal) return;

    if (['accepted', 'rejected', 'closed'].includes(status)) {
      const confirmed = window.confirm(
        `Move "${deal.title}" to ${dealStatusLabel(status)}? This action is recorded in the deal history.`,
      );

      if (!confirmed) return;
    }

    setBusyAction(`transition:${status}`);
    setActionError('');
    setSuccess('');

    try {
      const response = await dealsApi.transition(deal.id, status);
      setDeal(normalizeDeal(response));
      setSuccess(`Deal moved to ${dealStatusLabel(status)}.`);
      setActivityPage(1);
      onChanged?.();
    } catch (transitionError) {
      setActionError(dealErrorMessage(transitionError));
    } finally {
      setBusyAction('');
    }
  };

  const handleLinkDocument = async (document) => {
    if (!deal) return;

    setBusyAction(`link:${document.id}`);
    setActionError('');
    setSuccess('');

    try {
      await dealsApi.linkDocument(deal.id, document.id);
      setSuccess(`Linked "${document.name}" to this deal.`);
      setLinkOpen(false);
      setLinkSearch('');
      setDocumentPage(1);
      await loadDocuments();
      await loadDeal();
      onChanged?.();
    } catch (linkRequestError) {
      setActionError(dealErrorMessage(linkRequestError));
    } finally {
      setBusyAction('');
    }
  };

  const handleUnlinkDocument = async (document) => {
    if (!deal) return;

    const confirmed = window.confirm(`Unlink "${document.name}" from this deal?`);
    if (!confirmed) return;

    setBusyAction(`unlink:${document.id}`);
    setActionError('');
    setSuccess('');

    try {
      await dealsApi.unlinkDocument(deal.id, document.id);
      setSuccess(`Unlinked "${document.name}" from this deal.`);
      await loadDocuments();
      await loadDeal();
      onChanged?.();
    } catch (unlinkError) {
      setActionError(dealErrorMessage(unlinkError));
    } finally {
      setBusyAction('');
    }
  };

  const handleDownload = async (document) => {
    if (!document.isOwner && document.permission !== 'download') {
      setActionError('You only have view permission for this document.');
      return;
    }

    setBusyAction(`download:${document.id}`);
    setActionError('');

    try {
      const file = await documentsApi.download(document.id);
      downloadBlob(file, document.name);
    } catch (downloadError) {
      setActionError(dealErrorMessage(downloadError));
    } finally {
      setBusyAction('');
    }
  };

  const tabs = [
    { id: 'overview', label: 'Overview' },
    { id: 'activity', label: 'Activity' },
    { id: 'documents', label: 'Documents' },
    { id: 'meetings', label: 'Meetings' },
  ];

  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
      <div className="flex max-h-[92vh] w-full max-w-3xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
        <div className="flex items-start justify-between border-b border-gray-200 px-5 py-4">
          <div className="min-w-0">
            <div className="flex flex-wrap items-center gap-2">
              <h3 className="truncate text-lg font-semibold text-gray-900">
                {deal?.title || 'Deal details'}
              </h3>
              {deal && (
                <Badge variant={dealStatusVariant(deal.status)}>{deal.statusLabel}</Badge>
              )}
            </div>
            {deal && (
              <p className="mt-1 text-sm text-gray-500">
                {formatDealMoney(deal.proposedAmount, deal.currency)} &middot;{' '}
                {deal.counterpart?.name || 'Counterpart'} &middot;{' '}
                {dealRoleLabel(deal.counterpart?.role || deal.viewerRole)}
              </p>
            )}
          </div>
          <button
            type="button"
            onClick={onClose}
            className="rounded-full p-1 hover:bg-gray-100"
            aria-label="Close deal details"
          >
            <X size={20} />
          </button>
        </div>

        {deal && (
          <div className="flex gap-1 border-b border-gray-200 px-3">
            {tabs.map((item) => (
              <button
                key={item.id}
                type="button"
                onClick={() => setTab(item.id)}
                className={`border-b-2 px-3 py-2 text-sm font-medium transition ${
                  tab === item.id
                    ? 'border-primary-600 text-primary-700'
                    : 'border-transparent text-gray-500 hover:text-gray-700'
                }`}
              >
                {item.label}
              </button>
            ))}
          </div>
        )}

        <div className="flex-1 overflow-y-auto px-5 py-4">
          {isLoading ? (
            <div className="flex items-center justify-center gap-2 py-16 text-sm text-gray-500">
              <Loader2 size={18} className="animate-spin" />
              Loading deal...
            </div>
          ) : error ? (
            <div className="py-12 text-center">
              <AlertCircle size={28} className="mx-auto mb-3 text-error-500" />
              <p className="text-sm text-gray-700">{error}</p>
              <Button variant="outline" className="mt-4" onClick={loadDeal}>
                Try again
              </Button>
            </div>
          ) : !deal ? (
            <p className="py-12 text-center text-sm text-gray-500">Deal not available.</p>
          ) : (
            <>
              {(success || actionError) && (
                <div className="mb-4 space-y-2">
                  {success && (
                    <div className="flex items-start gap-2 rounded-lg border border-success-500/40 bg-success-50 p-3 text-sm text-success-700">
                      <CheckCircle2 size={16} className="mt-0.5 flex-shrink-0" />
                      <span>{success}</span>
                    </div>
                  )}
                  {actionError && (
                    <div className="flex items-start gap-2 rounded-lg border border-error-500/40 bg-error-50 p-3 text-sm text-error-700">
                      <AlertCircle size={16} className="mt-0.5 flex-shrink-0" />
                      <span>{actionError}</span>
                    </div>
                  )}
                </div>
              )}

              {tab === 'overview' && (
                <div className="space-y-5">
                  <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {detailRow(
                      dealAmountLabel(deal),
                      formatDealMoney(deal.proposedAmount, deal.currency),
                    )}
                    {detailRow('Currency', deal.currency)}
                    {detailRow('Expected close', formatDealDate(deal.expectedCloseDate))}
                    {detailRow('Last activity', formatDealDate(deal.lastActivityAt))}
                    {detailRow('Created', formatDealDate(deal.createdAt))}
                    {detailRow('Accepted', formatDealDate(deal.acceptedAt))}
                    {detailRow('Rejected', formatDealDate(deal.rejectedAt))}
                    {detailRow('Closed', formatDealDate(deal.closedAt))}
                  </div>

                  <div>
                    <h4 className="mb-2 text-sm font-semibold text-gray-900">Parties</h4>
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                      {[
                        { label: 'Entrepreneur', party: deal.entrepreneur },
                        { label: 'Investor', party: deal.investor },
                      ].map(({ label, party }) => (
                        <div
                          key={label}
                          className="flex items-start gap-3 rounded-lg border border-gray-200 p-3"
                        >
                          <Avatar
                            src={party?.avatarUrl}
                            alt={party?.name || label}
                            size="md"
                            className="flex-shrink-0"
                          />
                          <div className="min-w-0">
                            <p className="text-[11px] uppercase tracking-wide text-gray-500">
                              {label}
                            </p>
                            <p className="truncate text-sm font-medium text-gray-900">
                              {party?.name || 'Unknown'}
                            </p>
                            <p className="truncate text-xs text-gray-500">
                              {partySummary(party)}
                            </p>
                          </div>
                        </div>
                      ))}
                    </div>
                    <p className="mt-2 text-xs text-gray-500">
                      Proposed by{' '}
                      <span className="font-medium text-gray-700">
                        {deal.initiatedBy?.name || 'Unknown'}
                      </span>
                      {deal.isInitiator ? ' (you)' : ''}
                    </p>
                  </div>

                  {deal.description && (
                    <div>
                      <h4 className="mb-1 text-sm font-semibold text-gray-900">Description</h4>
                      <p className="whitespace-pre-line text-sm text-gray-600">
                        {deal.description}
                      </p>
                    </div>
                  )}

                  {(deal.permissions?.update || deal.permissions?.transition) && (
                    <div className="rounded-lg border border-gray-200 p-3">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <h4 className="text-sm font-semibold text-gray-900">Actions</h4>
                        {deal.permissions?.update && !editing && (
                          <Button
                            variant="outline"
                            size="sm"
                            leftIcon={<Pencil size={14} />}
                            onClick={startEditing}
                          >
                            Edit details
                          </Button>
                        )}
                      </div>

                      {deal.permissions?.transition && deal.allowedTransitions.length > 0 && (
                        <div className="mt-3 flex flex-wrap gap-2">
                          {deal.allowedTransitions.map((transition) => (
                            <Button
                              key={transition.value}
                              size="sm"
                              variant={transitionButtonVariant(transition.value)}
                              isLoading={busyAction === `transition:${transition.value}`}
                              disabled={Boolean(busyAction) && busyAction !== `transition:${transition.value}`}
                              onClick={() => handleTransition(transition.value)}
                            >
                              {transitionLabel(transition.value)}
                            </Button>
                          ))}
                        </div>
                      )}

                      {deal.allowedTransitions.length === 0 && (
                        <p className="mt-2 text-sm text-gray-500">
                          This deal is in a terminal state and can no longer change.
                        </p>
                      )}

                      {financialTermsLocked && (
                        <p className="mt-3 flex items-start gap-1.5 text-xs text-gray-500">
                          <Lock size={13} className="mt-0.5 flex-shrink-0" />
                          <span>
                            Financial terms (amount and currency) are locked because this deal
                            has been accepted or already has an escrow.
                          </span>
                        </p>
                      )}

                      {editing && (
                        <form onSubmit={saveDetails} className="mt-4 space-y-3 border-t border-gray-200 pt-4">
                          {financialTermsLocked && (
                            <div className="flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
                              <Lock size={14} className="mt-0.5 flex-shrink-0" />
                              <span>
                                Financial terms are locked once a deal is accepted or has an
                                escrow. The accepted amount and currency cannot be changed.
                              </span>
                            </div>
                          )}

                          <Input
                            label="Title"
                            value={form.title}
                            onChange={(event) =>
                              setForm((previous) => ({ ...previous, title: event.target.value }))
                            }
                            error={fieldErrors.title}
                            fullWidth
                            required
                          />

                          <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div className="sm:col-span-2">
                              <Input
                                label={
                                  financialTermsLocked
                                    ? 'Proposed amount (locked)'
                                    : 'Proposed amount'
                                }
                                value={form.proposedAmount}
                                onChange={(event) =>
                                  setForm((previous) => ({
                                    ...previous,
                                    proposedAmount: event.target.value,
                                  }))
                                }
                                error={fieldErrors.proposedAmount}
                                helperText={
                                  financialTermsLocked
                                    ? 'Locked after acceptance or once an escrow exists.'
                                    : undefined
                                }
                                inputMode="decimal"
                                disabled={financialTermsLocked}
                                fullWidth
                                required
                              />
                            </div>
                            <div>
                              <label className="mb-1 block text-sm font-medium text-gray-700">
                                Currency{financialTermsLocked ? ' (locked)' : ''}
                              </label>
                              <select
                                value={form.currency}
                                onChange={(event) =>
                                  setForm((previous) => ({
                                    ...previous,
                                    currency: event.target.value,
                                  }))
                                }
                                disabled={financialTermsLocked}
                                className="block w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/50 disabled:cursor-not-allowed disabled:bg-gray-100 disabled:text-gray-500"
                              >
                                {dealCurrencyOptions.map((option) => (
                                  <option key={option.value} value={option.value}>
                                    {option.value}
                                  </option>
                                ))}
                              </select>
                              {fieldErrors.currency && (
                                <p className="mt-1 text-sm text-error-500">
                                  {fieldErrors.currency}
                                </p>
                              )}
                            </div>
                          </div>

                          <div>
                            <label className="mb-1 block text-sm font-medium text-gray-700">
                              Expected close date
                            </label>
                            <input
                              type="date"
                              value={form.expectedCloseDate}
                              onChange={(event) =>
                                setForm((previous) => ({
                                  ...previous,
                                  expectedCloseDate: event.target.value,
                                }))
                              }
                              className="block w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/50"
                            />
                            {fieldErrors.expectedCloseDate && (
                              <p className="mt-1 text-sm text-error-500">
                                {fieldErrors.expectedCloseDate}
                              </p>
                            )}
                          </div>

                          <div>
                            <label className="mb-1 block text-sm font-medium text-gray-700">
                              Description
                            </label>
                            <textarea
                              value={form.description}
                              onChange={(event) =>
                                setForm((previous) => ({
                                  ...previous,
                                  description: event.target.value,
                                }))
                              }
                              rows={3}
                              className="block w-full rounded-md border border-gray-300 px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500/50"
                            />
                            {fieldErrors.description && (
                              <p className="mt-1 text-sm text-error-500">
                                {fieldErrors.description}
                              </p>
                            )}
                          </div>

                          <div className="flex items-center justify-end gap-2">
                            <Button
                              type="button"
                              variant="outline"
                              size="sm"
                              onClick={() => setEditing(false)}
                              disabled={isSaving}
                            >
                              Cancel
                            </Button>
                            <Button
                              type="submit"
                              size="sm"
                              isLoading={isSaving}
                              leftIcon={<Save size={14} />}
                            >
                              Save changes
                            </Button>
                          </div>
                        </form>
                      )}
                    </div>
                  )}
                </div>
              )}

              {tab === 'activity' && (
                <div>
                  {activityError && (
                    <div className="mb-3 flex items-start gap-2 rounded-lg border border-error-500/40 bg-error-50 p-3 text-sm text-error-700">
                      <AlertCircle size={16} className="mt-0.5 flex-shrink-0" />
                      <span>{activityError}</span>
                    </div>
                  )}

                  {isLoadingActivity ? (
                    <div className="flex items-center justify-center gap-2 py-12 text-sm text-gray-500">
                      <Loader2 size={18} className="animate-spin" />
                      Loading activity...
                    </div>
                  ) : activities.length === 0 ? (
                    <p className="py-12 text-center text-sm text-gray-500">
                      No activity has been recorded for this deal yet.
                    </p>
                  ) : (
                    <ol className="relative ml-2 space-y-4 border-l border-gray-200">
                      {activities.map((activity) => (
                        <li key={activity.id} className="ml-4">
                          <span className="absolute -left-1.5 mt-1.5 h-3 w-3 rounded-full border-2 border-white bg-primary-500" />
                          <div className="flex flex-wrap items-center gap-2">
                            <p className="text-sm font-medium text-gray-900">
                              {activity.actor?.name || 'System'}
                            </p>
                            <Badge variant="gray" size="sm">
                              {activity.actionLabel || activity.action}
                            </Badge>
                          </div>
                          <p className="mt-0.5 text-sm text-gray-600">
                            {activityDescription(activity)}
                          </p>
                          <p className="mt-0.5 text-xs text-gray-500">
                            {formatDealDateTime(activity.createdAt)}
                          </p>
                        </li>
                      ))}
                    </ol>
                  )}

                  {activityMeta.lastPage > 1 && (
                    <div className="mt-4 flex items-center justify-between border-t border-gray-200 pt-3">
                      <Button
                        variant="outline"
                        size="sm"
                        leftIcon={<ChevronLeft size={14} />}
                        disabled={isLoadingActivity || activityMeta.currentPage <= 1}
                        onClick={() => setActivityPage((value) => Math.max(1, value - 1))}
                      >
                        Previous
                      </Button>
                      <span className="text-xs text-gray-500">
                        Page {activityMeta.currentPage} of {activityMeta.lastPage}
                      </span>
                      <Button
                        variant="outline"
                        size="sm"
                        rightIcon={<ChevronRight size={14} />}
                        disabled={
                          isLoadingActivity || activityMeta.currentPage >= activityMeta.lastPage
                        }
                        onClick={() => setActivityPage((value) => value + 1)}
                      >
                        Next
                      </Button>
                    </div>
                  )}
                </div>
              )}

              {tab === 'meetings' && (
                <div className="space-y-3">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-sm text-gray-600">
                      Meetings linked to this deal. Only deal participants can be invited.
                    </p>
                    <Link
                      to="/calendar"
                      className="text-sm font-medium text-primary-600 hover:text-primary-500"
                    >
                      Open calendar
                    </Link>
                  </div>

                  {meetingError && (
                    <div className="flex items-start gap-2 rounded-lg border border-error-500/40 bg-error-50 p-3 text-sm text-error-700">
                      <AlertCircle size={16} className="mt-0.5 flex-shrink-0" />
                      <span>{meetingError}</span>
                    </div>
                  )}

                  {isLoadingMeetings ? (
                    <div className="flex items-center justify-center gap-2 py-12 text-sm text-gray-500">
                      <Loader2 size={18} className="animate-spin" />
                      Loading meetings...
                    </div>
                  ) : meetings.length === 0 ? (
                    <p className="py-12 text-center text-sm text-gray-500">
                      No meetings are linked to this deal yet. Schedule one from the calendar
                      and select this deal.
                    </p>
                  ) : (
                    <div className="space-y-2">
                      {meetings.map((meeting) => {
                        const state = meetingVisualState(meeting);

                        return (
                          <div
                            key={meeting.id}
                            className="flex flex-wrap items-start justify-between gap-2 rounded-lg border border-gray-200 p-3"
                          >
                            <div className="min-w-0">
                              <p className="truncate text-sm font-medium text-gray-900">
                                {meeting.title}
                              </p>
                              <p className="mt-0.5 text-xs text-gray-500">
                                {formatViewerDateTime(meeting.startsAt)} ·{' '}
                                {meeting.timezone} · {meetingTypeLabel(meeting.meetingType)}
                              </p>
                              {meeting.viewerInvitation && (
                                <p className="mt-0.5 text-xs capitalize text-gray-500">
                                  Your invitation: {meeting.viewerInvitation.status}
                                </p>
                              )}
                            </div>
                            <Badge variant={meetingStatusVariant(meeting.status)} size="sm">
                              {state.label}
                            </Badge>
                          </div>
                        );
                      })}
                    </div>
                  )}

                  {meetingMeta.lastPage > 1 && (
                    <div className="mt-4 flex items-center justify-between border-t border-gray-200 pt-3">
                      <Button
                        variant="outline"
                        size="sm"
                        leftIcon={<ChevronLeft size={14} />}
                        disabled={isLoadingMeetings || meetingMeta.currentPage <= 1}
                        onClick={() => setMeetingPage((value) => Math.max(1, value - 1))}
                      >
                        Previous
                      </Button>
                      <span className="text-xs text-gray-500">
                        Page {meetingMeta.currentPage} of {meetingMeta.lastPage}
                      </span>
                      <Button
                        variant="outline"
                        size="sm"
                        rightIcon={<ChevronRight size={14} />}
                        disabled={
                          isLoadingMeetings || meetingMeta.currentPage >= meetingMeta.lastPage
                        }
                        onClick={() => setMeetingPage((value) => value + 1)}
                      >
                        Next
                      </Button>
                    </div>
                  )}
                </div>
              )}

              {tab === 'documents' && (
                <div className="space-y-3">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-sm text-gray-600">
                      Only documents you are authorized to view are shown.
                    </p>
                    {deal.permissions?.linkDocument && (
                      <Button
                        variant="outline"
                        size="sm"
                        leftIcon={<Link2 size={14} />}
                        onClick={() => {
                          setLinkOpen((value) => !value);
                          setLinkSearch('');
                        }}
                      >
                        {linkOpen ? 'Close picker' : 'Link document'}
                      </Button>
                    )}
                  </div>

                  {linkOpen && (
                    <div className="rounded-lg border border-gray-200 p-3">
                      <Input
                        placeholder="Search your documents..."
                        value={linkSearch}
                        onChange={(event) => setLinkSearch(event.target.value)}
                        startAdornment={<Search size={16} />}
                        fullWidth
                      />

                      <div className="mt-2 max-h-52 space-y-2 overflow-y-auto">
                        {isLoadingLinkResults ? (
                          <div className="flex items-center justify-center gap-2 py-6 text-sm text-gray-500">
                            <Loader2 size={16} className="animate-spin" />
                            Loading documents...
                          </div>
                        ) : linkError ? (
                          <p className="py-3 text-sm text-error-600">{linkError}</p>
                        ) : linkResults.length === 0 ? (
                          <p className="py-3 text-sm text-gray-500">
                            No additional documents are available to link.
                          </p>
                        ) : (
                          linkResults.map((document) => (
                            <div
                              key={document.id}
                              className="flex items-center justify-between gap-2 rounded border border-gray-100 px-2 py-2"
                            >
                              <div className="flex min-w-0 items-center gap-2">
                                <FileText size={16} className="flex-shrink-0 text-gray-400" />
                                <div className="min-w-0">
                                  <p className="truncate text-sm text-gray-800">{document.name}</p>
                                  <p className="text-[11px] text-gray-500">
                                    {documentTypeLabel(document)} &middot;{' '}
                                    {formatFileSize(document.size)}
                                  </p>
                                </div>
                              </div>
                              <Button
                                size="xs"
                                variant="outline"
                                isLoading={busyAction === `link:${document.id}`}
                                disabled={Boolean(busyAction)}
                                onClick={() => handleLinkDocument(document)}
                              >
                                Link
                              </Button>
                            </div>
                          ))
                        )}
                      </div>
                    </div>
                  )}

                  {documentError && (
                    <div className="flex items-start gap-2 rounded-lg border border-error-500/40 bg-error-50 p-3 text-sm text-error-700">
                      <AlertCircle size={16} className="mt-0.5 flex-shrink-0" />
                      <span>{documentError}</span>
                    </div>
                  )}

                  {isLoadingDocuments ? (
                    <div className="flex items-center justify-center gap-2 py-12 text-sm text-gray-500">
                      <Loader2 size={18} className="animate-spin" />
                      Loading documents...
                    </div>
                  ) : documents.length === 0 ? (
                    <div className="py-12 text-center">
                      <FileText size={28} className="mx-auto mb-2 text-gray-300" />
                      <p className="text-sm text-gray-500">
                        No documents are linked to this deal yet.
                      </p>
                    </div>
                  ) : (
                    <div className="divide-y divide-gray-100 rounded-lg border border-gray-200">
                      {documents.map((document) => (
                        <div
                          key={document.id}
                          className="flex flex-wrap items-center justify-between gap-2 px-3 py-3"
                        >
                          <div className="flex min-w-0 items-center gap-2">
                            <FileText size={18} className="flex-shrink-0 text-primary-500" />
                            <div className="min-w-0">
                              <p className="truncate text-sm font-medium text-gray-900">
                                {document.name}
                              </p>
                              <p className="text-[11px] text-gray-500">
                                {documentTypeLabel(document)} &middot;{' '}
                                {formatFileSize(document.size)} &middot; Owner:{' '}
                                {document.owner?.name || 'Unknown'}
                                {document.sharedWithMe ? ' - shared with you' : ''}
                              </p>
                            </div>
                          </div>

                          <div className="flex flex-wrap items-center gap-2">
                            {(document.isOwner || document.permission === 'download') && (
                              <Button
                                size="xs"
                                variant="outline"
                                leftIcon={<Download size={12} />}
                                isLoading={busyAction === `download:${document.id}`}
                                disabled={Boolean(busyAction)}
                                onClick={() => handleDownload(document)}
                              >
                                Download
                              </Button>
                            )}
                            {deal.permissions?.linkDocument && (
                              <Button
                                size="xs"
                                variant="ghost"
                                leftIcon={<Unlink size={12} />}
                                isLoading={busyAction === `unlink:${document.id}`}
                                disabled={Boolean(busyAction)}
                                onClick={() => handleUnlinkDocument(document)}
                              >
                                Unlink
                              </Button>
                            )}
                          </div>
                        </div>
                      ))}
                    </div>
                  )}

                  {documentMeta.lastPage > 1 && (
                    <div className="flex items-center justify-between border-t border-gray-200 pt-3">
                      <Button
                        variant="outline"
                        size="sm"
                        leftIcon={<ChevronLeft size={14} />}
                        disabled={isLoadingDocuments || documentMeta.currentPage <= 1}
                        onClick={() => setDocumentPage((value) => Math.max(1, value - 1))}
                      >
                        Previous
                      </Button>
                      <span className="text-xs text-gray-500">
                        Page {documentMeta.currentPage} of {documentMeta.lastPage}
                      </span>
                      <Button
                        variant="outline"
                        size="sm"
                        rightIcon={<ChevronRight size={14} />}
                        disabled={
                          isLoadingDocuments || documentMeta.currentPage >= documentMeta.lastPage
                        }
                        onClick={() => setDocumentPage((value) => value + 1)}
                      >
                        Next
                      </Button>
                    </div>
                  )}
                </div>
              )}
            </>
          )}
        </div>

        <div className="flex items-center justify-between border-t border-gray-200 px-5 py-3">
          <div className="flex items-center gap-3 text-xs text-gray-500">
            <span className="inline-flex items-center gap-1">
              <Users size={13} /> {deal?.counterpart?.name || 'Deal'}
            </span>
            <span className="inline-flex items-center gap-1">
              <Clock size={13} /> {formatDealDate(deal?.lastActivityAt)}
            </span>
          </div>
          <Button variant="outline" size="sm" onClick={onClose}>
            Close
          </Button>
        </div>
      </div>
    </div>
  );
};
