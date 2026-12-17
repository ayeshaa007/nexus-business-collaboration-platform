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
