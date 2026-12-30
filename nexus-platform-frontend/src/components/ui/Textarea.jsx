import React, { forwardRef, useId } from 'react';

export const Textarea = forwardRef(
  (
    {
      label,
      error,
      helperText,
      fullWidth = false,
      className = '',
      id,
      required,
      disabled,
      rows = 3,
      'aria-describedby': ariaDescribedBy,
      'aria-invalid': ariaInvalid,
      ...props
    },
    ref
  ) => {
    const generatedId = useId();
    const textareaId = id || generatedId;
    const errorId = `${textareaId}-error`;
    const helperId = `${textareaId}-helper`;
    const widthClass = fullWidth ? 'w-full' : '';
    const describedBy =
      [ariaDescribedBy, error ? errorId : null, helperText && !error ? helperId : null]
        .filter(Boolean)
        .join(' ') || undefined;

    return (
      <div className={`${widthClass} ${className}`}>
        {label && (
          <label htmlFor={textareaId} className="form-label">
            {label}
            {required && (
              <span className="ml-0.5 text-error-500" aria-hidden="true">
                *
              </span>
            )}
          </label>
        )}
        <textarea
          ref={ref}
          id={textareaId}
          rows={rows}
          required={required}
          disabled={disabled}
          className={`form-control min-h-[96px] resize-y ${error ? 'form-control-error' : ''}`}
          aria-invalid={error ? 'true' : ariaInvalid}
          aria-describedby={describedBy}
          {...props}
        />
        {error && (
          <p id={errorId} className="form-error">
            {error}
          </p>
        )}
        {helperText && !error && (
          <p id={helperId} className="form-helper">
            {helperText}
          </p>
        )}
      </div>
    );
  }
);

Textarea.displayName = 'Textarea';
