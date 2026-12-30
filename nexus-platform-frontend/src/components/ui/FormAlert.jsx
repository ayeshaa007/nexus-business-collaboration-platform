import React from 'react';
import { AlertCircle, AlertTriangle, CheckCircle2, Info } from 'lucide-react';

const variantStyles = {
  error: {
    container:
      'border-error-500/40 bg-error-50 text-error-700',
    Icon: AlertCircle,
  },
  success: {
    container:
      'border-success-500/40 bg-success-50 text-success-700',
    Icon: CheckCircle2,
  },
  warning: {
    container:
      'border-amber-300 bg-amber-50 text-amber-800',
    Icon: AlertTriangle,
  },
  info: {
    container:
      'border-primary-200 bg-primary-50 text-primary-800',
    Icon: Info,
  },
};

export const FormAlert = ({
  variant = 'error',
  title,
  children,
  className = '',
  role,
}) => {
  const style = variantStyles[variant] || variantStyles.error;
  const Icon = style.Icon;
  const defaultRole = variant === 'error' ? 'alert' : 'status';

  return (
    <div
      role={role || defaultRole}
      className={`flex items-start gap-2 rounded-lg border px-3.5 py-3 text-sm ${style.container} ${className}`}
    >
      <Icon size={16} className="mt-0.5 flex-shrink-0" aria-hidden="true" />
      <div className="min-w-0 flex-1">
        {title && <p className="font-semibold">{title}</p>}
        {children && <p className={title ? 'mt-0.5' : ''}>{children}</p>}
      </div>
    </div>
  );
};
