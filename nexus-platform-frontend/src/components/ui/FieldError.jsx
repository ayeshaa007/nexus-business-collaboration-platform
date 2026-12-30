import React from 'react';
import { AlertCircle } from 'lucide-react';

export const FieldError = ({ id, children, className = '' }) => {
  if (!children) return null;

  return (
    <p id={id} className={`form-error ${className}`}>
      <AlertCircle size={13} className="mt-0.5 flex-shrink-0" aria-hidden="true" />
      <span>{children}</span>
    </p>
  );
};
