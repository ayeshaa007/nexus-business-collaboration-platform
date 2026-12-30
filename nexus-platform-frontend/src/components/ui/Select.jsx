import React, { forwardRef, useId } from 'react';

export const Select = forwardRef(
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
      children,
      'aria-describedby': ariaDescribedBy,
      'aria-invalid': ariaInvalid,
      ...props
    },
    ref
  ) => {
    const generatedId = useId();
    const selectId = id || generatedId;
    const errorId = `${selectId}-error`;
    const helperId = `${selectId}-helper`;
    const widthClass = fullWidth ? 'w-full' : '';
    const describedBy =
      [ariaDescribedBy, error ? errorId : null, helperText && !error ? helperId : null]
        .filter(Boolean)
        .join(' ') || undefined;

    return (
      <div className={`${widthClass} ${className}`}>
        {label && (
          <label htmlFor={selectId} className="form-label">
            {label}
            {required && (
              <span className="ml-0.5 text-error-500" aria-hidden="true">
                *
              </span>
            )}
          </label>
        )}
        <select
          ref={ref}
          id={selectId}
          required={required}
          disabled={disabled}
          className={`form-control form-select ${error ? 'form-control-error' : ''}`}
          aria-invalid={error ? 'true' : ariaInvalid}
          aria-describedby={describedBy}
          {...props}
        >
          {children}
        </select>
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

Select.displayName = 'Select';
