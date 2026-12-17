import React, { useCallback, useEffect, useRef, useState } from 'react';
import {
  AlertCircle,
  Check,
  CheckCircle,
  Download,
  Eye,
  FileText,
  Info,
  Loader2,
  PenLine,
  RefreshCw,
  Share2,
  Trash2,
  Upload,
  X,
} from 'lucide-react';
import { Card, CardBody, CardHeader } from '../../components/ui/Card';
import { Button } from '../../components/ui/Button';
import { Badge } from '../../components/ui/Badge';
import { DocumentUploadModal } from '../../components/documents/DocumentUploadModal';
import { ShareDocumentModal } from '../../components/documents/ShareDocumentModal';
import { useAuth } from '../../context/AuthContext';
import { documentsApi } from '../../api/documents';
import { normalizeDocument } from '../../utils/apiModels';
import {
  documentErrorMessage,
  documentTypeLabel,
  downloadBlob,
  formatDocumentDate,
  formatDocumentDateTime,
  formatFileSize,
} from '../../utils/documents';

// Signature Pad component (demo only — the result never leaves the browser).
const SignaturePad = ({ onSave, onCancel }) => {
  const canvasRef = useRef(null);
  const [drawing, setDrawing] = useState(false);
  const [hasDrawn, setHasDrawn] = useState(false);

  useEffect(() => {
    const canvas = canvasRef.current;
    const ctx = canvas.getContext('2d');
    ctx.strokeStyle = '#1e3a8a';
    ctx.lineWidth = 2;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
  }, []);

  const getPos = (event) => {
    const rect = canvasRef.current.getBoundingClientRect();
    const src = event.touches ? event.touches[0] : event;
    return { x: src.clientX - rect.left, y: src.clientY - rect.top };
  };

  const startDraw = (event) => {
    event.preventDefault();
    const ctx = canvasRef.current.getContext('2d');
    const { x, y } = getPos(event);
    ctx.beginPath();
    ctx.moveTo(x, y);
    setDrawing(true);
  };

  const draw = (event) => {
    event.preventDefault();
    if (!drawing) return;
    const ctx = canvasRef.current.getContext('2d');
    const { x, y } = getPos(event);
    ctx.lineTo(x, y);
    ctx.stroke();
    setHasDrawn(true);
  };

  const stopDraw = () => setDrawing(false);

  const clear = () => {
    const canvas = canvasRef.current;
    canvas.getContext('2d').clearRect(0, 0, canvas.width, canvas.height);
    setHasDrawn(false);
  };

  const save = () => {
    if (!hasDrawn) return;
    onSave(canvasRef.current.toDataURL());
  };

  return (
    <div className="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
      <div className="bg-white rounded-2xl shadow-2xl w-full max-w-lg">
        <div className="flex items-center justify-between px-5 py-4 border-b border-gray-200">
          <div className="flex items-center gap-2">
            <PenLine size={18} className="text-primary-600" />
            <h3 className="text-lg font-semibold text-gray-900">Demo Signature</h3>
          </div>
          <button type="button" onClick={onCancel} className="p-1 hover:bg-gray-100 rounded-full">
            <X size={20} />
          </button>
        </div>
        <div className="p-5 space-y-4">
          <div className="flex items-start gap-2 rounded-lg bg-warning-50 border border-warning-500/40 p-3 text-xs text-warning-700">
            <Info size={14} className="mt-0.5 flex-shrink-0" />
            <span>
              This is a simulated signature for demonstration only. It is not legally binding, is
              not stored on the server, and does not modify the document file.
            </span>
          </div>
          <div className="border-2 border-dashed border-gray-300 rounded-xl overflow-hidden bg-gray-50">
            <canvas
              ref={canvasRef}
              width={460}
              height={160}
              className="w-full touch-none cursor-crosshair"
              onMouseDown={startDraw}
              onMouseMove={draw}
              onMouseUp={stopDraw}
              onMouseLeave={stopDraw}
              onTouchStart={startDraw}
              onTouchMove={draw}
              onTouchEnd={stopDraw}
            />
          </div>
          <p className="text-xs text-gray-400 text-center">Sign above using mouse or touch</p>
        </div>
        <div className="flex justify-between px-5 pb-5 gap-3">
          <Button variant="outline" size="sm" onClick={clear}>
            Clear
          </Button>
          <div className="flex gap-2">
            <Button variant="outline" size="sm" onClick={onCancel}>
              Cancel
            </Button>
            <Button size="sm" disabled={!hasDrawn} onClick={save} leftIcon={<Check size={14} />}>
              Apply Demo Signature
            </Button>
          </div>
        </div>
      </div>
    </div>
  );
};

const DocumentPreview = ({ doc, signatures, onClose, onDownload, canDownload }) => (
  <div className="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div className="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col">
      <div className="flex items-center justify-between px-5 py-4 border-b border-gray-200">
        <div className="flex items-center gap-2 min-w-0">
          <FileText size={18} className="text-primary-600 flex-shrink-0" />
          <h3 className="text-lg font-semibold text-gray-900 truncate">{doc.name}</h3>
        </div>
        <button type="button" onClick={onClose} className="p-1 hover:bg-gray-100 rounded-full">
          <X size={20} />
        </button>
      </div>

      <div className="flex-1 overflow-y-auto p-6 bg-gray-50 space-y-4">
        <div className="flex items-start gap-2 rounded-lg bg-warning-50 border border-warning-500/40 p-3 text-xs text-warning-700">
          <Info size={14} className="mt-0.5 flex-shrink-0" />
          <span>
            Preview shows document metadata only. Download the original file to view its contents.
            Signatures below are demo-only and are not legally binding.
          </span>
        </div>

        <div className="bg-white rounded-xl shadow p-6 space-y-3 text-sm text-gray-700">
          <div className="text-center border-b pb-4">
            <p className="text-xs uppercase tracking-widest text-gray-400 mb-1">
              Business Nexus · Document Chamber
            </p>
            <h2 className="text-xl font-bold text-gray-900 break-all">{doc.name}</h2>
            <p className="text-xs text-gray-400 mt-1">
              Uploaded {formatDocumentDateTime(doc.createdAt)}
            </p>
          </div>

          <dl className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <dt className="text-xs text-gray-500">Category</dt>
              <dd className="font-medium">{doc.categoryLabel}</dd>
            </div>
            <div>
              <dt className="text-xs text-gray-500">File type</dt>
              <dd className="font-medium">
                {documentTypeLabel(doc)}
                {doc.extension ? ` (.${doc.extension})` : ''}
              </dd>
            </div>
            <div>
              <dt className="text-xs text-gray-500">Size</dt>
              <dd className="font-medium">{formatFileSize(doc.size)}</dd>
            </div>
            <div>
              <dt className="text-xs text-gray-500">Owner</dt>
              <dd className="font-medium">{doc.owner?.name || 'Unknown owner'}</dd>
            </div>
          </dl>

          {doc.description && (
            <div className="pt-3 border-t border-gray-200">
              <p className="text-xs text-gray-500 mb-1">Description</p>
              <p className="text-sm text-gray-700 whitespace-pre-line">{doc.description}</p>
            </div>
          )}

          <div className="pt-4 border-t border-gray-200 space-y-2">
            <p className="font-semibold text-gray-800 flex items-center gap-2">
              Demo signatures
              <Badge variant="warning" size="sm">Not legally binding</Badge>
            </p>
            {signatures.length > 0 ? (
              signatures.map((signature) => (
                <div
                  key={`${signature.userId}-${signature.signedAt}`}
                  className="flex items-center gap-2 p-2 bg-green-50 border border-green-200 rounded-lg"
                >
                  <CheckCircle size={16} className="text-green-600" />
                  <div>
                    <p className="text-sm font-medium">{signature.name}</p>
                    <p className="text-xs text-gray-500">
                      Demo signed: {formatDocumentDateTime(signature.signedAt)}
                    </p>
                  </div>
                </div>
              ))
            ) : (
              <p className="text-gray-400 italic text-sm">No demo signatures yet</p>
            )}
          </div>
        </div>
      </div>

      <div className="px-5 py-4 border-t border-gray-200 flex justify-end gap-2">
        <Button
          variant="outline"
          leftIcon={<Download size={14} />}
          disabled={!canDownload}
          onClick={onDownload}
        >
          Download
        </Button>
        <Button variant="outline" onClick={onClose}>
          Close
        </Button>
      </div>
    </div>
  </div>
);

export const DocumentChamberPage = () => {
  const { user } = useAuth();
  const [documents, setDocuments] = useState([]);
  const [demoSignatures, setDemoSignatures] = useState({});
  const [signingDoc, setSigningDoc] = useState(null);
  const [previewDoc, setPreviewDoc] = useState(null);
  const [shareDocument, setShareDocument] = useState(null);
  const [uploadOpen, setUploadOpen] = useState(false);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState('');
  const [actionError, setActionError] = useState('');
  const [success, setSuccess] = useState('');
  const [busyId, setBusyId] = useState(null);

  const loadDocuments = useCallback(async () => {
    setIsLoading(true);
    setError('');

    try {
      const response = await documentsApi.list({ scope: 'all', per_page: 50 });
      setDocuments((response.data || []).map(normalizeDocument).filter(Boolean));
    } catch (loadError) {
      setDocuments([]);
      setError(documentErrorMessage(loadError));
    } finally {
      setIsLoading(false);
    }
  }, []);

  useEffect(() => {
    loadDocuments();
  }, [loadDocuments]);

  const signaturesFor = (doc) => demoSignatures[doc?.id] || [];

  const handleSign = () => {
    if (!signingDoc || !user) return;

    setDemoSignatures((previous) => {
      const existing = previous[signingDoc.id] || [];
      if (existing.some((signature) => signature.userId === user.id)) {
        return previous;
      }

      return {
        ...previous,
        [signingDoc.id]: [
          ...existing,
          { userId: user.id, name: user.name, signedAt: new Date().toISOString() },
        ],
      };
    });

    setSigningDoc(null);
    setSuccess('Demo signature applied locally. It is not legally binding and was not stored.');
  };

  const handleUploaded = () => {
    setSuccess('Document uploaded successfully.');
    setActionError('');
    loadDocuments();
  };

  const handleDownload = async (doc) => {
    if (!doc.isOwner && doc.permission !== 'download') {
      setActionError('You only have view permission for this document.');
      return;
    }

    setBusyId(doc.id);
    setActionError('');

    try {
      const file = await documentsApi.download(doc.id);
      downloadBlob(file, doc.name);
    } catch (downloadError) {
      setActionError(documentErrorMessage(downloadError));
    } finally {
      setBusyId(null);
    }
  };

  const handleDelete = async (doc) => {
    if (!doc.isOwner) return;

    const confirmed = window.confirm(`Delete “${doc.name}”? This cannot be undone from the app.`);
    if (!confirmed) return;

    setBusyId(doc.id);
    setActionError('');

    try {
      await documentsApi.remove(doc.id);
      setDocuments((previous) => previous.filter((item) => item.id !== doc.id));
      setSuccess(`“${doc.name}” was deleted.`);
    } catch (deleteError) {
      setActionError(documentErrorMessage(deleteError));
    } finally {
      setBusyId(null);
    }
  };

  const stats = {
    total: documents.length,
    owned: documents.filter((doc) => doc.isOwner).length,
    shared: documents.filter((doc) => doc.sharedWithMe).length,
    signed: Object.values(demoSignatures).filter((signatures) => signatures.length > 0).length,
  };

  const canDownload = (doc) => doc.isOwner || doc.permission === 'download';

  return (
    <div className="space-y-6 animate-fade-in">
      <div className="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Document Chamber</h1>
          <p className="text-gray-600">Review deal documents and try the demo signing flow</p>
        </div>
        <Button leftIcon={<Upload size={16} />} onClick={() => setUploadOpen(true)}>
          Upload Document
        </Button>
      </div>

      <div className="flex items-start gap-2 rounded-lg bg-warning-50 border border-warning-500/40 p-3 text-sm text-warning-700">
        <Info size={16} className="mt-0.5 flex-shrink-0" />
        <span>
          Signatures in the Document Chamber are a <strong>demo only</strong>. They are not legally
          binding, are kept in your browser session, and are not attached to the stored file.
        </span>
      </div>

      {success && (
        <div className="flex items-start gap-2 rounded-lg bg-success-50 border border-success-500/40 p-3 text-sm text-success-700">
          <CheckCircle size={16} className="mt-0.5 flex-shrink-0" />
          <span>{success}</span>
        </div>
      )}

      {actionError && (
        <div className="flex items-start gap-2 rounded-lg bg-error-50 border border-error-500/40 p-3 text-sm text-error-700">
          <AlertCircle size={16} className="mt-0.5 flex-shrink-0" />
          <span>{actionError}</span>
        </div>
      )}

      <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
        {[
          { label: 'Total', value: stats.total, color: 'text-gray-900', bg: 'bg-gray-50' },
          { label: 'My Documents', value: stats.owned, color: 'text-gray-600', bg: 'bg-gray-50' },
          { label: 'Shared with Me', value: stats.shared, color: 'text-yellow-700', bg: 'bg-yellow-50' },
          { label: 'Demo Signed', value: stats.signed, color: 'text-green-700', bg: 'bg-green-50' },
        ].map((stat) => (
          <Card key={stat.label} className={stat.bg}>
            <CardBody>
              <p className="text-sm text-gray-500">{stat.label}</p>
              <p className={`text-2xl font-bold ${stat.color}`}>{stat.value}</p>
            </CardBody>
          </Card>
        ))}
      </div>

      <Card>
        <CardHeader className="flex items-center justify-between">
          <h2 className="text-lg font-semibold text-gray-900">Documents</h2>
          <Button
            variant="outline"
            size="sm"
            leftIcon={<RefreshCw size={14} />}
            onClick={loadDocuments}
            disabled={isLoading}
          >
            Refresh
          </Button>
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
                onClick={loadDocuments}
              >
                Try again
              </Button>
            </div>
          ) : documents.length === 0 ? (
            <div className="flex flex-col items-center justify-center py-12 text-center">
              <div className="bg-gray-100 p-4 rounded-full mb-3">
                <FileText size={26} className="text-gray-400" />
              </div>
              <h3 className="text-base font-medium text-gray-900">No documents yet</h3>
              <p className="text-sm text-gray-600 mt-1 max-w-sm">
                Upload a document to review it in the chamber.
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
            <div className="space-y-3">
              {documents.map((doc) => {
                const signatures = signaturesFor(doc);
                const hasDemoSignature = signatures.length > 0;

                return (
                  <div
                    key={doc.id}
                    className="flex flex-col sm:flex-row sm:items-center gap-4 p-4 border border-gray-200 rounded-xl hover:bg-gray-50 transition-colors"
                  >
                    <div className="p-3 bg-primary-50 rounded-xl flex-shrink-0 self-start sm:self-center">
                      <FileText size={22} className="text-primary-600" />
                    </div>

                    <div className="flex-1 min-w-0 space-y-1">
                      <div className="flex flex-wrap items-center gap-2">
                        <p className="text-sm font-semibold text-gray-900 truncate">{doc.name}</p>
                        <Badge variant="gray" size="sm">{doc.categoryLabel}</Badge>
                        {hasDemoSignature && (
                          <Badge variant="success" size="sm">
                            <span className="flex items-center gap-1">
                              <CheckCircle size={10} /> Demo signed
                            </span>
                          </Badge>
                        )}
                        {doc.sharedWithMe && (
                          <Badge variant="primary" size="sm">Shared with me</Badge>
                        )}
                      </div>
                      <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-500">
                        <span>
                          {documentTypeLabel(doc)} · {formatFileSize(doc.size)}
                        </span>
                        <span>By {doc.owner?.name || 'Unknown owner'}</span>
                        <span>{formatDocumentDate(doc.createdAt)}</span>
                      </div>
                      {hasDemoSignature && (
                        <div className="flex flex-wrap items-center gap-1 pt-1">
                          {signatures.map((signature) => (
                            <div
                              key={`${signature.userId}-${signature.signedAt}`}
                              className="flex items-center gap-1 text-xs text-green-700 bg-green-50 px-2 py-0.5 rounded-full"
                            >
                              <CheckCircle size={10} />
                              {signature.name}
                            </div>
                          ))}
                        </div>
                      )}
                    </div>

                    <div className="flex flex-wrap items-center gap-2 flex-shrink-0">
                      <Button
                        variant="outline"
                        size="sm"
                        leftIcon={<Eye size={14} />}
                        onClick={() => setPreviewDoc(doc)}
                      >
                        Preview
                      </Button>
                      <Button
                        size="sm"
                        leftIcon={<PenLine size={14} />}
                        onClick={() => setSigningDoc(doc)}
                      >
                        Sign (Demo)
                      </Button>
                      {doc.isOwner && (
                        <Button
                          variant="ghost"
                          size="sm"
                          className="p-2"
                          title="Share"
                          aria-label={`Share ${doc.name}`}
                          onClick={() => setShareDocument(doc)}
                        >
                          <Share2 size={16} />
                        </Button>
                      )}
                      <Button
                        variant="ghost"
                        size="sm"
                        className="p-2"
                        title={canDownload(doc) ? 'Download' : 'View-only access'}
                        aria-label={`Download ${doc.name}`}
                        disabled={busyId === doc.id || !canDownload(doc)}
                        onClick={() => handleDownload(doc)}
                      >
                        {busyId === doc.id ? (
                          <Loader2 size={16} className="animate-spin" />
                        ) : (
                          <Download size={16} />
                        )}
                      </Button>
                      {doc.isOwner && (
                        <Button
                          variant="ghost"
                          size="sm"
                          className="p-2 text-error-500 hover:bg-error-50"
                          title="Delete"
                          aria-label={`Delete ${doc.name}`}
                          disabled={busyId === doc.id}
                          onClick={() => handleDelete(doc)}
                        >
                          <Trash2 size={16} />
                        </Button>
                      )}
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </CardBody>
      </Card>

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

      {signingDoc && (
        <SignaturePad onSave={handleSign} onCancel={() => setSigningDoc(null)} />
      )}

      {previewDoc && (
        <DocumentPreview
          doc={previewDoc}
          signatures={signaturesFor(previewDoc)}
          canDownload={canDownload(previewDoc)}
          onDownload={() => handleDownload(previewDoc)}
          onClose={() => setPreviewDoc(null)}
        />
      )}
    </div>
  );
};
