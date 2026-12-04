import React, { useEffect, useRef, useState } from 'react';
import { AlertCircle, FileText, Upload, X } from 'lucide-react';
import { Button } from '../ui/Button';
import { documentsApi } from '../../api/documents';
import {
  documentCategories,
  documentErrorMessage,
  formatFileSize,
} from '../../utils/documents';

const emptyForm = {
  category: 'other',
  description: '',
};

export const DocumentUploadModal = ({ isOpen, onClose, onUploaded }) => {
  const [file, setFile] = useState(null);
  const [form, setForm] = useState(emptyForm);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [error, setError] = useState('');
  const fileInputRef = useRef(null);

  useEffect(() => {
    if (!isOpen) return;

    setFile(null);
    setForm(emptyForm);
    setError('');
    setIsSubmitting(false);
    if (fileInputRef.current) {
      fileInputRef.current.value = '';
    }
  }, [isOpen]);

  if (!isOpen) return null;

  const handleFile = (selected) => {
    if (!selected) return;
    setFile(selected);
    setError('');
  };

  const handleDrop = (event) => {
    event.preventDefault();
    handleFile(event.dataTransfer.files?.[0]);
  };

  const handleSubmit = async (event) => {
    event.preventDefault();

    if (!file) {
      setError('Select a file to upload.');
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
      setError(documentErrorMessage(uploadError));
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <div className="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
      <div className="bg-white rounded-2xl shadow-2xl w-full max-w-lg max-h-[90vh] flex flex-col">
        <div className="flex items-center justify-between px-5 py-4 border-b border-gray-200">
          <div className="flex items-center gap-2">
            <Upload size={18} className="text-primary-600" />
            <h3 className="text-lg font-semibold text-gray-900">Upload Document</h3>
          </div>
          <button type="button" onClick={onClose} className="p-1 hover:bg-gray-100 rounded-full">
            <X size={20} />
          </button>
        </div>

        <form onSubmit={handleSubmit} className="flex-1 overflow-y-auto p-5 space-y-4">
          <div
            onClick={() => fileInputRef.current?.click()}
            onDragOver={(event) => event.preventDefault()}
            onDrop={handleDrop}
            className="border-2 border-dashed border-gray-300 rounded-xl p-6 text-center cursor-pointer hover:border-primary-400 hover:bg-primary-50 transition-colors"
          >
            <Upload size={30} className="mx-auto text-gray-300 mb-2" />
            {file ? (
              <>
                <p className="text-sm font-medium text-gray-900 break-all">{file.name}</p>
                <p className="text-xs text-gray-500 mt-1">{formatFileSize(file.size)}</p>
              </>
            ) : (
              <>
                <p className="text-sm font-medium text-gray-600">Click or drop a file here</p>
                <p className="text-xs text-gray-400 mt-1">
                  PDF, DOC/DOCX, XLS/XLSX, PPT/PPTX, TXT, CSV, PNG, JPG · up to 10 MB
                </p>
              </>
            )}
            <input
              ref={fileInputRef}
              type="file"
              className="hidden"
              accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.png,.jpg,.jpeg"
              onChange={(event) => handleFile(event.target.files?.[0])}
            />
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Category</label>
            <select
              className="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-primary-500"
              value={form.category}
              onChange={(event) => setForm((previous) => ({ ...previous, category: event.target.value }))}
            >
              {documentCategories.map((category) => (
                <option key={category.value} value={category.value}>
                  {category.label}
                </option>
              ))}
            </select>
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">
              Description <span className="text-gray-400 font-normal">(optional)</span>
            </label>
            <textarea
              className="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:border-primary-500"
              rows={3}
              maxLength={1000}
              placeholder="Add a short description for this document"
              value={form.description}
              onChange={(event) => setForm((previous) => ({ ...previous, description: event.target.value }))}
            />
          </div>

          {error && (
            <div className="flex items-start gap-2 rounded-lg bg-error-50 border border-error-500/40 p-3 text-sm text-error-700">
              <AlertCircle size={16} className="mt-0.5 flex-shrink-0" />
              <span>{error}</span>
            </div>
          )}

          <div className="flex items-center gap-2 text-xs text-gray-500">
            <FileText size={14} />
            Files are stored privately and only accessible through authorized downloads.
          </div>
        </form>

        <div className="px-5 py-4 border-t border-gray-200 flex justify-end gap-2">
          <Button type="button" variant="outline" onClick={onClose} disabled={isSubmitting}>
            Cancel
          </Button>
          <Button
            type="submit"
            onClick={handleSubmit}
            isLoading={isSubmitting}
            disabled={!file}
            leftIcon={<Upload size={14} />}
          >
            Upload Document
          </Button>
        </div>
      </div>
    </div>
  );
};
