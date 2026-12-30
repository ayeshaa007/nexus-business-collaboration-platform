import React from 'react';
import { Check, Circle } from 'lucide-react';
import { getPasswordRequirements } from '../../utils/authValidation';

export const PasswordRequirements = ({
  password = '',
  confirmation = '',
  id,
  className = '',
}) => {
  const requirements = getPasswordRequirements(password, confirmation);

  return (
    <div
      id={id}
      className={`mt-2 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2.5 ${className}`}
      aria-live="polite"
    >
      <p className="text-xs font-medium text-gray-600">Password requirements</p>
      <ul className="mt-1.5 grid gap-1.5 sm:grid-cols-2">
        {requirements.map((requirement) => (
          <li
            key={requirement.key}
            className={`flex items-center gap-1.5 text-xs ${
              requirement.met ? 'text-success-700' : 'text-gray-500'
            }`}
          >
            {requirement.met ? (
              <Check
                size={13}
                className="flex-shrink-0 text-success-600"
                aria-hidden="true"
              />
            ) : (
              <Circle
                size={9}
                className="ml-0.5 flex-shrink-0 text-gray-300"
                aria-hidden="true"
              />
            )}
            <span>{requirement.label}</span>
            <span className="sr-only">
              {requirement.met ? ' — requirement met' : ' — requirement not met'}
            </span>
          </li>
        ))}
      </ul>
    </div>
  );
};
