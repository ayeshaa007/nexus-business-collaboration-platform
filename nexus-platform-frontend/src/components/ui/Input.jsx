import React, { forwardRef, useId, useState } from 'react';
import { Eye, EyeOff } from 'lucide-react';

export const Input = forwardRef(
  (
    {
      label,
      error,
      helperText,
      startAdornment,
      endAdornment,
      fullWidth = false,
      className = '',
      id,
      type = 'text',
      required,
      disabled,
      'aria-describedby': ariaDescribedBy,
      'aria-invalid': ariaInvalid,
      ...props
    },
    ref
  ) => {
    const generatedId = useId();
    const inputId = id || generatedId;
    const errorId = `${inputId}-error`;
    const helperId = `${inputId}-helper`;
    const [showPassword, setShowPassword] = useState(false);

    const isPassword = type === 'password';
    const inputType = isPassword && showPassword ? 'text' : type;
    const widthClass = fullWidth ? 'w-full' : '';
    const hasRightSide = Boolean(endAdornment) || isPassword;
    const startPadding = startAdornment ? 'pl-11' : '';
    const endPadding = hasRightSide ? (endAdornment && isPassword ? 'pr-20' : 'pr-11') : '';
    const describedBy =
      [ariaDescribedBy, error ? errorId : null, helperText && !error ? helperId : null]
        .filter(Boolean)
        .join(' ') || undefined;

    return (
      <div className={`${widthClass} ${className}`}>
        {label && (
          <label htmlFor={inputId} className="form-label">
            {label}
            {required && (
              <span className="ml-0.5 text-error-500" aria-hidden="true">
                *
              </span>
            )}
          </label>
        )}
        <div className="relative">
          {startAdornment && (
            <div
              className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-400"
              aria-hidden="true"
            >
              {startAdornment}
            </div>
          )}
          <input
            ref={ref}
            id={inputId}
            type={inputType}
            required={required}
            disabled={disabled}
            className={`form-control ${error ? 'form-control-error' : ''} ${startPadding} ${endPadding}`}
            aria-invalid={error ? 'true' : ariaInvalid}
            aria-describedby={describedBy}
            {...props}
          />
          {hasRightSide && (
            <div className="absolute inset-y-0 right-0 flex items-center gap-1 pr-2.5">
              {endAdornment && (
                <span className="flex items-center text-gray-400">{endAdornment}</span>
              )}
              {isPassword && (
                <button
                  type="button"
                  onClick={() => setShowPassword((previous) => !previous)}
                  disabled={disabled}
                  aria-label={showPassword ? 'Hide password' : 'Show password'}
                  aria-pressed={showPassword}
                  className="rounded-md p-1.5 text-gray-400 transition-colors hover:text-gray-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-500 disabled:cursor-not-allowed disabled:opacity-50"
                >
                  {showPassword ? (
                    <EyeOff size={17} aria-hidden="true" />
                  ) : (
                    <Eye size={17} aria-hidden="true" />
                  )}
                </button>
              )}
            </div>
          )}
        </div>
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

Input.displayName = 'Input';
