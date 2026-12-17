import React, { useCallback, useEffect, useState } from 'react';
import {
  AlertCircle,
  CheckCircle2,
  Clock,
  Loader2,
  Share2,
  ShieldOff,
  UserPlus,
  X,
} from 'lucide-react';
import { Button } from '../ui/Button';
import { Badge } from '../ui/Badge';
import { documentsApi } from '../../api/documents';
import { usersApi } from '../../api/users';
import { normalizeDocumentShare, normalizeUser } from '../../utils/apiModels';
import { documentErrorMessage, formatDocumentDateTime } from '../../utils/documents';

const emptyForm = {
  recipientId: '',
  permission: 'view',
  expiresAt: '',
};

const permissionLabels = {
  view: 'Can view',
  download: 'Can view & download',
};

export const ShareDocumentModal = ({ isOpen, document, onClose, onChanged }) => {
  const [shares, setShares] = useState([]);
  const [recipients, setRecipients] = useState([]);
  const [form, setForm] = useState(emptyForm);
  const [isLoading, setIsLoading] = useState(false);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [revokingId, setRevokingId] = useState(null);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');

  const loadShares = useCallback(async () => {
    if (!document) return;

    setIsLoading(true);
    setError('');

    try {
      const page = await documentsApi.shares(document.id, { per_page: 50 });
      setShares((page.data || []).map(normalizeDocumentShare).filter(Boolean));
    } catch (loadError) {
      setError(documentErrorMessage(loadError));
    } finally {
      setIsLoading(false);
    }
  }, [document]);

  useEffect(() => {
    if (!isOpen || !document) return;

    setForm(emptyForm);
    setError('');
    setSuccess('');
    loadShares();

    let isActive = true;

    usersApi
      .discover({ per_page: 50 })
      .then((page) => {
        if (isActive) {
          setRecipients((page.data || []).map(normalizeUser).filter(Boolean));
        }
      })
      .catch((recipientError) => {
        if (isActive) setError(documentErrorMessage(recipientError));
      });

    return () => {
      isActive = false;
    };
  }, [isOpen, document, loadShares]);

  if (!isOpen || !document) return null;

  const handleSubmit = async (event) => {
    event.preventDefault();

    if (!form.recipientId) {
      setError('Select a recipient to share this document with.');
      return;
    }

    setIsSubmitting(true);
    setError('');
    setSuccess('');

    const payload = {
      recipientId: form.recipientId,
      permission: form.permission,
    };

    if (form.expiresAt) {
      const expiresAt = new Date(form.expiresAt);
      if (Number.isNaN(expiresAt.getTime())) {
        setError('Enter a valid expiration date.');
        setIsSubmitting(false);
        return;
      }
      payload.expiresAt = expiresAt.toISOString();
    }

    try {
      await documentsApi.share(document.id, payload);
      setForm(emptyForm);
      setSuccess('Document shared successfully.');
      await loadShares();
      onChanged?.();
    } catch (shareError) {
      setError(documentErrorMessage(shareError));
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleRevoke = async (shareId) => {
    setRevokingId(shareId);
    setError('');
    setSuccess('');

    try {
      await documentsApi.revokeShare(document.id, shareId);
      setSuccess('Share revoked. The recipient can no longer access this document.');
      await loadShares();
      onChanged?.();
    } catch (revokeError) {
      setError(documentErrorMessage(revokeError));
    } finally {
      setRevokingId(null);
    }
  };

  return (
    <div className="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
      <div className="bg-white rounded-2xl shadow-2xl w-full max-w-xl max-h-[90vh] flex flex-col">
        <div className="flex items-center justify-between px-5 py-4 border-b border-gray-200">
          <div className="flex items-center gap-2 min-w-0">
            <Share2 size={18} className="text-primary-600 flex-shrink-0" />
            <div className="min-w-0">
              <h3 className="text-lg font-semibold text-gray-900">Share Document</h3>
              <p className="text-xs text-gray-500 truncate">{document.name}</p>
            </div>
          </div>
          <button type="button" onClick={onClose} className="p-1 hover:bg-gray-100 rounded-full">
            <X size={20} />
          </button>
        </div>

        <div className="flex-1 overflow-y-auto p-5 space-y-5">
          {error && (
            <div className="flex items-start gap-2 rounded-lg bg-error-50 border border-error-500/40 p-3 text-sm text-error-700">
              <AlertCircle size={16} className="mt-0.5 flex-shrink-0" />
              <span>{error}</span>
            </div>
          )}

          {success && (
            <div className="flex items-start gap-2 rounded-lg bg-success-50 border border-success-500/40 p-3 text-sm text-success-700">
              <CheckCircle2 size={16} className="mt-0.5 flex-shrink-0" />
              <span>{success}</span>
            </div>
          )}

          <form onSubmit={handleSubmit} className="space-y-3">
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Recipient</label>
              <select
                className="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-primary-500"
                value={form.recipientId}
                onChange={(event) =>
                  setForm((previous) => ({ ...previous, recipientId: event.target.value }))
                }
              >
                <option value="">Select a user…</option>
                {recipients.map((recipient) => (
                  <option key={recipient.id} value={recipient.id}>
                    {recipient.name} · {recipient.role === 'investor' ? 'Investor' : 'Entrepreneur'}
                  </option>
                ))}
              </select>
              {recipients.length === 0 && (
                <p className="text-xs text-gray-500 mt-1">
                  No eligible recipients found in your network yet.
                </p>
              )}
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">Permission</label>
                <select
                  className="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-primary-500"
                  value={form.permission}
                  onChange={(event) =>
                    setForm((previous) => ({ ...previous, permission: event.target.value }))
                  }
                >
                  <option value="view">Can view</option>
                  <option value="download">Can view & download</option>
                </select>
              </div>
              <div>
                <label className="block text-sm font-medium text-gray-700 mb-1">
                  Expires <span className="text-gray-400 font-normal">(optional)</span>
                </label>
                <input
                  type="datetime-local"
                  className="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-primary-500"
                  value={form.expiresAt}
                  onChange={(event) =>
                    setForm((previous) => ({ ...previous, expiresAt: event.target.value }))
                  }
                />
              </div>
            </div>

            <Button
              type="submit"
              size="sm"
              isLoading={isSubmitting}
              disabled={!form.recipientId}
              leftIcon={<UserPlus size={14} />}
            >
              Share Document
            </Button>
          </form>

          <div className="pt-4 border-t border-gray-200">
            <h4 className="text-sm font-semibold text-gray-900 mb-2">People with access</h4>

            {isLoading ? (
              <div className="flex items-center gap-2 text-sm text-gray-500 py-3">
                <Loader2 size={16} className="animate-spin" />
                Loading shares…
              </div>
            ) : shares.length === 0 ? (
              <p className="text-sm text-gray-500 py-2">
                This document is private. Share it to give someone access.
              </p>
            ) : (
              <ul className="divide-y divide-gray-100">
                {shares.map((share) => {
                  const isRevoked = Boolean(share.revokedAt);
                  const isExpired = share.isExpired;

                  return (
                    <li key={share.id} className="py-3 flex items-start justify-between gap-3">
                      <div className="min-w-0">
                        <p className="text-sm font-medium text-gray-900 truncate">
                          {share.recipient?.name || 'Unknown user'}
                        </p>
                        <p className="text-xs text-gray-500">
                          {permissionLabels[share.permission] || share.permission}
                          {share.expiresAt ? ` · Expires ${formatDocumentDateTime(share.expiresAt)}` : ''}
                        </p>
                        <div className="flex items-center gap-2 mt-1">
                          {isRevoked ? (
                            <Badge variant="error" size="sm">
                              <ShieldOff size={10} className="mr-1" /> Revoked
                            </Badge>
                          ) : isExpired ? (
                            <Badge variant="warning" size="sm">
                              <Clock size={10} className="mr-1" /> Expired
                            </Badge>
                          ) : (
                            <Badge variant="success" size="sm">Active</Badge>
                          )}
                        </div>
                      </div>

                      {!isRevoked && (
                        <Button
                          variant="outline"
                          size="xs"
                          className="text-error-600 border-error-200 hover:bg-error-50"
                          isLoading={revokingId === share.id}
                          onClick={() => handleRevoke(share.id)}
                        >
                          Revoke
                        </Button>
                      )}
                    </li>
                  );
                })}
              </ul>
            )}
          </div>
        </div>

        <div className="px-5 py-4 border-t border-gray-200 flex justify-end">
          <Button type="button" variant="outline" onClick={onClose}>
            Done
          </Button>
        </div>
      </div>
    </div>
  );
};
