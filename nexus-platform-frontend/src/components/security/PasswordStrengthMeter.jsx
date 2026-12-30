import React from 'react';
import { PasswordRequirements } from '../auth/PasswordRequirements';

/**
 * Backwards-compatible alias. The previous component advertised rules that
 * the backend does not enforce; it now renders the real backend requirements.
 */
export const PasswordStrengthMeter = ({ password = '', confirmation = '' }) => (
  <PasswordRequirements password={password} confirmation={confirmation} />
);
