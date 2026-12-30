import React, { useEffect, useRef, useState } from 'react';
import { FileText, Upload, X } from 'lucide-react';
import { Button } from '../ui/Button';
import { Select } from '../ui/Select';
import { Textarea } from '../ui/Textarea';
import { FormAlert } from '../ui/FormAlert';
import { FieldError } from '../ui/FieldError';
import { documentsApi } from '../../api/documents';
import {
  documentCategories,
  documentErrorMessage,
  documentFieldErrors,
  formatFileSize,
  validateDocumentFile,
  validateDocumentUploadForm,
} from '../../utils/documents';

const emptyForm = {
  category: 'other',
  description: '',
};

export const DocumentUploadModal = ({ isOpen, onClose, onUploaded }) => {
  const [file, setFile] = useState(null);
  const [form, setForm] = useState(emptyForm);
  const [fieldErrors, setFieldErrors] = useState({});
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [error, setError] = useState('');
  const fileInputRef = useRef(null);
  const dropzoneRef = useRef(null);

  useEffect(() => {
    if (!isOpen) return;

    setFile(null);
    setForm(emptyForm);
    setFieldErrors({});
    setError('');
    setIsSubmitting(false);
    if (fileInputRef.current) {
      fileInputRef.current.value = '';
    }
  }, [isOpen]);

  if (!isOpen) return null;

  const handleFile = (selected) => {
    if (!selected) return;

    const fileError = validateDocumentFile(selected);
    setFile(selected);
    setFieldErrors((previous) => ({ ...previous, file: fileError || undefined }));
    setError('');
  };

  const handleDrop = (event) => {
    event.preventDefault();
    handleFile(event.dataTransfer.files?.[0]);
  };

  const updateField = (key, value) => {
    setForm((previous) => ({ ...previous, [key]: value }));
    setFieldErrors((previous) => ({ ...previous, [key]: undefined }));
    setError('');
  };

  const handleSubmit = async (event) => {
    event.preventDefault();

    const validationErrors = validateDocumentUploadForm({
      file,
      category: form.category,
      description: form.description,
    });
    setFieldErrors(validationErrors);

    if (Object.keys(validationErrors).length > 0) {
      if (validationErrors.file) {
        dropzoneRef.current?.focus();
      }
      return;
    }

    setIsSubmitting(true);
    setError('');

    const formData = new FormData();
    formData.append('file', file);
    formData.append('category', form.category);
    if (form.description.trim()) {
      formData.append('description', form.description.trim());
    }

    try {
      const created = await documentsApi.upload(formData);
      onUploaded?.(created);
      onClose?.();
    } catch (uploadError) {
      const nextFieldErrors = documentFieldErrors(uploadError);
      setFieldErrors(nextFieldErrors);
      if (Object.keys(nextFieldErrors).length === 0) {
        setError(documentErrorMessage(uploadError));
      }
    } finally {
      setIsSubmitting(false);
    }
  };

  const fileError = fieldErrors.file;

  return (
    <div className="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
      <div className="bg-white rounded-2xl shadow-2xl w-full max-w-lg max-h-[90vh] flex flex-col">
        <div className="flex items-center justify-between px-5 py-4 border-b border-gray-200">
          <div className="flex items-center gap-2">
            <Upload size={18} className="text-primary-600" aria-hidden="true" />
            <h3 className="text-lg font-semibold text-gray-900">Upload Document</h3>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="p-1 hover:bg-gray-100 rounded-full focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500"
            aria-label="Close document upload"
          >
            <X size={20} aria-hidden="true" />
          </button>
        </div>

        <form onSubmit={handleSubmit} className="flex-1 flex flex-col min-h-0" noValidate>
          <div className="flex-1 overflow-y-auto p-5 space-y-4">
            {error && <FormAlert>{error}</FormAlert>}

            <div>
              <div
                ref={dropzoneRef}
                role="button"
                tabIndex={0}
                aria-label={
                  file ? `Selected file ${file.name}. Choose a different file` : 'Choose a file to upload'
                }
                aria-describedby={
                  fileError
                    ? 'document-file-error'
                    : !file
                      ? 'document-file-helper'
                      : undefined
                }
                aria-invalid={fileError ? 'true' : undefined}
                onClick={() => fileInputRef.current?.click()}
                onKeyDown={(event) => {
                  if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    fileInputRef.current?.click();
                  }
                }}
                onDragOver={(event) => event.preventDefault()}
                onDrop={handleDrop}
                className={`border-2 border-dashed rounded-xl p-6 text-center cursor-pointer transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 ${
                  fileError
                    ? 'border-error-500 bg-error-50/30'
                    : 'border-gray-300 hover:border-primary-400 hover:bg-primary-50'
                }`}
              >
                <Upload size={30} className="mx-auto text-gray-300 mb-2" aria-hidden="true" />
                {file ? (
                  <>
                    <p className="text-sm font-medium text-gray-900 break-all">{file.name}</p>
                    <p className="text-xs text-gray-500 mt-1">
                      {formatFileSize(file.size)} · Click or drop to replace
                    </p>
                  </>
                ) : (
                  <>
                    <p className="text-sm font-medium text-gray-600">Click or drop a file here</p>
                    <p id="document-file-helper" className="text-xs text-gray-400 mt-1">
                      PDF, DOC/DOCX, XLS/XLSX, PPT/PPTX, TXT, CSV, PNG, JPG · up to 10 MB
                    </p>
                  </>
                )}
                <input
                  ref={fileInputRef}
                  id="document-file"
                  type="file"
                  className="sr-only"
                  accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.png,.jpg,.jpeg"
                  onChange={(event) => handleFile(event.target.files?.[0])}
                  aria-invalid={fileError ? 'true' : undefined}
                  aria-describedby={
                    fileError
                      ? 'document-file-error'
                      : !file
                        ? 'document-file-helper'
                        : undefined
                  }
                />
              </div>
              <FieldError id="document-file-error">{fileError}</FieldError>
            </div>

            <Select
              label="Category"
              value={form.category}
              onChange={(event) => updateField('category', event.target.value)}
              error={fieldErrors.category}
              required
              fullWidth
              disabled={isSubmitting}
            >
              {documentCategories.map((category) => (
                <option key={category.value} value={category.value}>
                  {category.label}
                </option>
              ))}
            </Select>

            <Textarea
              label="Description (optional)"
              rows={3}
              maxLength={1000}
              placeholder="Add a short description for this document"
              value={form.description}
              onChange={(event) => updateField('description', event.target.value)}
              error={fieldErrors.description}
              helperText={`${form.description.length}/1000 characters`}
              fullWidth
              disabled={isSubmitting}
            />

            <div className="flex items-center gap-2 text-xs text-gray-500">
              <FileText size={14} aria-hidden="true" />
              Files are stored privately and only accessible through authorized downloads.
            </div>
          </div>

          <div className="px-5 py-4 border-t border-gray-200 flex justify-end gap-2">
            <Button type="button" variant="outline" onClick={onClose} disabled={isSubmitting}>
              Cancel
            </Button>
            <Button
              type="submit"
              isLoading={isSubmitting}
              leftIcon={<Upload size={14} />}
            >
              Upload Document
            </Button>
          </div>
        </form>
      </div>
    </div>
  );
};
