import React, { forwardRef, useId } from 'react';

export const Checkbox = forwardRef(
  (
    {
      label,
      error,
      className = '',
      id,
      disabled,
      'aria-describedby': ariaDescribedBy,
      'aria-invalid': ariaInvalid,
      ...props
    },
    ref
  ) => {
    const generatedId = useId();
    const checkboxId = id || generatedId;
    const errorId = `${checkboxId}-error`;
    const describedBy =
      [ariaDescribedBy, error ? errorId : null].filter(Boolean).join(' ') || undefined;

    return (
      <div className={className}>
        <div className="flex items-start gap-2">
          <input
            ref={ref}
            id={checkboxId}
            type="checkbox"
            disabled={disabled}
            className="form-checkbox mt-0.5"
            aria-invalid={error ? 'true' : ariaInvalid}
            aria-describedby={describedBy}
            {...props}
          />
          {label && (
            <label
              htmlFor={checkboxId}
              className={`text-sm leading-5 ${
                disabled ? 'cursor-not-allowed text-gray-400' : 'cursor-pointer text-gray-700'
              }`}
            >
              {label}
            </label>
          )}
        </div>
        {error && (
          <p id={errorId} className="form-error">
            {error}
          </p>
        )}
      </div>
    );
  }
);

Checkbox.displayName = 'Checkbox';
