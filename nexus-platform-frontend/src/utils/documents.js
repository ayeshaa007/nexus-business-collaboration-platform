import { normalizeFieldErrors } from './validation.js';

export const MAX_DOCUMENT_SIZE_BYTES = 10 * 1024 * 1024;

export const DOCUMENT_EXTENSIONS = [
  'pdf',
  'doc',
  'docx',
  'xls',
  'xlsx',
  'ppt',
  'pptx',
  'txt',
  'csv',
  'png',
  'jpg',
  'jpeg',
];

export const validateDocumentFile = (file) => {
  if (!file) return 'Select a file to upload.';

  const extension = String(file.name || '').split('.').pop().toLowerCase();
  if (!DOCUMENT_EXTENSIONS.includes(extension)) {
    return 'Choose a PDF, DOC/DOCX, XLS/XLSX, PPT/PPTX, TXT, CSV, PNG or JPG file.';
  }

  if (Number(file.size) > MAX_DOCUMENT_SIZE_BYTES) {
    return 'The file must not be larger than 10 MB.';
  }

  return '';
};

export const validateDocumentUploadForm = ({ file = null, category = '', description = '' } = {}) => {
  const errors = {};

  const fileError = validateDocumentFile(file);
  if (fileError) errors.file = fileError;

  if (!documentCategories.some((item) => item.value === category)) {
    errors.category = 'Select a document category.';
  }

  if (String(description).length > 1000) {
    errors.description = 'The description must not exceed 1000 characters.';
  }

  return errors;
};

export const validateShareForm = ({ recipientId = '', permission = '', expiresAt = '' } = {}) => {
  const errors = {};

  if (!String(recipientId).trim()) {
    errors.recipientId = 'Select a recipient to share this document with.';
  }

  if (!['view', 'download'].includes(permission)) {
    errors.permission = 'Select a sharing permission.';
  }

  if (expiresAt) {
    const date = new Date(expiresAt);
    if (Number.isNaN(date.getTime())) {
      errors.expiresAt = 'Enter a valid expiration date.';
    } else if (date.getTime() <= Date.now()) {
      errors.expiresAt = 'The expiration date must be in the future.';
    }
  }

  return errors;
};

export const documentFieldErrors = (error) => normalizeFieldErrors(error);

export const documentCategories = [
  { value: 'pitch_deck', label: 'Pitch Deck' },
  { value: 'financial', label: 'Financial' },
  { value: 'legal', label: 'Legal' },
  { value: 'market_research', label: 'Market Research' },
  { value: 'product', label: 'Product' },
  { value: 'other', label: 'Other' },
];

export const documentScopes = [
  { value: 'all', label: 'All Documents' },
  { value: 'owned', label: 'My Documents' },
  { value: 'shared', label: 'Shared with Me' },
];

const typeLabels = {
  pdf: 'PDF',
  doc: 'Document',
  docx: 'Document',
  xls: 'Spreadsheet',
  xlsx: 'Spreadsheet',
  ppt: 'Presentation',
  pptx: 'Presentation',
  txt: 'Text',
  csv: 'CSV',
  png: 'Image',
  jpg: 'Image',
  jpeg: 'Image',
};

export const documentTypeLabel = (document) => {
  const extension = (document?.extension || '').toLowerCase();
  return typeLabels[extension] || 'File';
};

export const formatFileSize = (bytes) => {
  const size = Number(bytes) || 0;

  if (size < 1024) {
    return `${size} B`;
  }

  const units = ['KB', 'MB', 'GB'];
  let value = size / 1024;
  let unit = 0;

  while (value >= 1024 && unit < units.length - 1) {
    value /= 1024;
    unit += 1;
  }

  return `${value.toFixed(value >= 10 ? 0 : 1)} ${units[unit]}`;
};

export const formatDocumentDate = (value) => {
  if (!value) return '—';

  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return '—';

  return date.toLocaleDateString(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  });
};

export const formatDocumentDateTime = (value) => {
  if (!value) return '—';

  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return '—';

  return date.toLocaleString(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
};

export const activityLabels = {
  uploaded: 'Uploaded the document',
  shared: 'Shared the document',
  viewed: 'Accessed the document',
  downloaded: 'Downloaded the document',
  share_revoked: 'Revoked a document share',
  deleted: 'Deleted the document',
};

export const documentErrorMessage = (error) => {
  if (!error) return 'Something went wrong. Please try again.';

  if (error.status === 0) {
    return 'Unable to reach the server. Please check your connection and try again.';
  }

  if (error.status === 401 || error.status === 419) {
    return 'Your session has expired. Please sign in again.';
  }

  if (error.status === 403) {
    return 'You do not have permission to perform this action.';
  }

  if (error.status === 404) {
    return 'The requested document could not be found.';
  }

  if (error.errors) {
    const first = Object.values(error.errors)[0];
    if (Array.isArray(first) && first.length > 0) {
      return first[0];
    }
  }

  return error.message || 'Something went wrong. Please try again.';
};

export const downloadBlob = ({ blob, filename }, fallbackName = 'document') => {
  const url = window.URL.createObjectURL(blob);
  const link = document.createElement('a');
  link.href = url;
  link.download = filename || fallbackName;
  document.body.appendChild(link);
  link.click();
  link.remove();

  // Give the browser a moment to start the download before releasing the URL.
  window.setTimeout(() => window.URL.revokeObjectURL(url), 1000);
};

export const demoStatusMeta = {
  draft: { label: 'Draft', variant: 'gray' },
  in_review: { label: 'In Review', variant: 'warning' },
  signed: { label: 'Signed (Demo)', variant: 'success' },
};
