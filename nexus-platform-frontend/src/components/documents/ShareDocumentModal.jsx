import React, { useCallback, useEffect, useRef, useState } from 'react';
import {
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
import { Select } from '../ui/Select';
import { Input } from '../ui/Input';
import { FormAlert } from '../ui/FormAlert';
import { documentsApi } from '../../api/documents';
import { usersApi } from '../../api/users';
import { normalizeDocumentShare, normalizeUser } from '../../utils/apiModels';
import {
  documentErrorMessage,
  documentFieldErrors,
  formatDocumentDateTime,
  validateShareForm,
} from '../../utils/documents';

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
  const [fieldErrors, setFieldErrors] = useState({});
  const [isLoading, setIsLoading] = useState(false);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [revokingId, setRevokingId] = useState(null);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');
  const recipientRef = useRef(null);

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
    setFieldErrors({});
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

  const updateField = (key, value) => {
    setForm((previous) => ({ ...previous, [key]: value }));
    setFieldErrors((previous) => ({ ...previous, [key]: undefined }));
    setError('');
    setSuccess('');
  };

  const validateField = (field) => () => {
    const message = validateShareForm(form)[field] || '';
    setFieldErrors((previous) => ({ ...previous, [field]: message || undefined }));
  };

  const handleSubmit = async (event) => {
    event.preventDefault();
    setError('');
    setSuccess('');

    const validationErrors = validateShareForm(form);
    setFieldErrors(validationErrors);

    if (Object.keys(validationErrors).length > 0) {
      if (validationErrors.recipientId) {
        recipientRef.current?.focus();
      }
      return;
    }

    setIsSubmitting(true);

    const payload = {
      recipientId: form.recipientId,
      permission: form.permission,
    };

    if (form.expiresAt) {
      payload.expiresAt = new Date(form.expiresAt).toISOString();
    }

    try {
      await documentsApi.share(document.id, payload);
      setForm(emptyForm);
      setFieldErrors({});
      setSuccess('Document shared successfully.');
      await loadShares();
      onChanged?.();
    } catch (shareError) {
      const nextFieldErrors = documentFieldErrors(shareError);
      setFieldErrors(nextFieldErrors);
      if (Object.keys(nextFieldErrors).length === 0) {
        setError(documentErrorMessage(shareError));
      }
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
            <Share2 size={18} className="text-primary-600 flex-shrink-0" aria-hidden="true" />
            <div className="min-w-0">
              <h3 className="text-lg font-semibold text-gray-900">Share Document</h3>
              <p className="text-xs text-gray-500 truncate">{document.name}</p>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="p-1 hover:bg-gray-100 rounded-full focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
            aria-label="Close share document dialog"
          >
            <X size={20} aria-hidden="true" />
          </button>
        </div>

        <div className="flex-1 overflow-y-auto p-5 space-y-5">
          {error && <FormAlert>{error}</FormAlert>}

          {success && (
            <FormAlert variant="success">
              <span className="inline-flex items-center gap-1.5">
                <CheckCircle2 size={15} className="flex-shrink-0" aria-hidden="true" />
                {success}
              </span>
            </FormAlert>
          )}

          <form onSubmit={handleSubmit} className="space-y-3" noValidate>
            <Select
              ref={recipientRef}
              label="Recipient"
              value={form.recipientId}
              onChange={(event) => updateField('recipientId', event.target.value)}
              onBlur={validateField('recipientId')}
              error={fieldErrors.recipientId}
              helperText={
                recipients.length === 0
                  ? 'No eligible recipients found in your network yet.'
                  : undefined
              }
              required
              fullWidth
              disabled={isSubmitting}
            >
              <option value="">Select a user…</option>
              {recipients.map((recipient) => (
                <option key={recipient.id} value={recipient.id}>
                  {recipient.name} · {recipient.role === 'investor' ? 'Investor' : 'Entrepreneur'}
                </option>
              ))}
            </Select>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <Select
                label="Permission"
                value={form.permission}
                onChange={(event) => updateField('permission', event.target.value)}
                onBlur={validateField('permission')}
                error={fieldErrors.permission}
                required
                fullWidth
                disabled={isSubmitting}
              >
                <option value="view">Can view</option>
                <option value="download">Can view &amp; download</option>
              </Select>
              <Input
                label="Expires (optional)"
                type="datetime-local"
                value={form.expiresAt}
                onChange={(event) => updateField('expiresAt', event.target.value)}
                onBlur={validateField('expiresAt')}
                error={fieldErrors.expiresAt}
                fullWidth
                disabled={isSubmitting}
              />
            </div>

            <Button
              type="submit"
              size="sm"
              isLoading={isSubmitting}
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
