import React from 'react';
import { AlertTriangle } from 'lucide-react';

export const DEMO_NOTICE_LABEL = 'Demo — Not functional';

/**
 * Banner for security controls that are visible in the UI but have no backend
 * implementation yet. It keeps the affordances honest instead of implying that
 * password changes, 2FA or session management actually work.
 */
export const DemoNotice = ({ children, className = '' }) => (
  <div
    role="note"
    className={`flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800 ${className}`}
  >
    <AlertTriangle size={16} className="mt-0.5 flex-shrink-0 text-amber-600" />
    <div>
      <p className="font-semibold">{DEMO_NOTICE_LABEL}</p>
      {children && <p className="mt-0.5 text-xs text-amber-700">{children}</p>}
    </div>
  </div>
);
