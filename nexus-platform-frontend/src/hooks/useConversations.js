import { useCallback, useEffect, useRef, useState } from 'react';
import { conversationsApi } from '../api/conversations';
import { normalizeConversation } from '../utils/apiModels';

// Conversation list refresh cadence. Messages poll faster while a chat is open.
const POLL_INTERVAL_MS = 15000;

/**
 * Loads the signed-in user's conversations and keeps them fresh with light polling.
 *
 * Polling pauses while the tab is hidden so background tabs do not burn requests.
 */
export const useConversations = ({ enabled = true } = {}) => {
  const [conversations, setConversations] = useState([]);
  const [isLoading, setIsLoading] = useState(true);
  const [error, setError] = useState(null);
  const isMountedRef = useRef(true);
  const hasLoadedRef = useRef(false);

  const load = useCallback(
    async ({ silent = false } = {}) => {
      if (!enabled) return;

      if (!silent && !hasLoadedRef.current) {
        setIsLoading(true);
      }

      try {
        const { data } = await conversationsApi.list();
        if (!isMountedRef.current) return;

        setConversations((data ?? []).map(normalizeConversation));
        setError(null);
        hasLoadedRef.current = true;
      } catch (loadError) {
        if (!isMountedRef.current) return;
        // Keep the last good list on background failures; surface first-load errors.
        if (!silent && !hasLoadedRef.current) {
          setError(loadError);
        }
      } finally {
        if (isMountedRef.current) {
          setIsLoading(false);
        }
      }
    },
    [enabled],
  );

  useEffect(() => {
    isMountedRef.current = true;
    return () => {
      isMountedRef.current = false;
    };
  }, []);

  useEffect(() => {
    if (!enabled) return undefined;

    load();

    const interval = setInterval(() => {
      if (document.visibilityState === 'visible') {
        load({ silent: true });
      }
    }, POLL_INTERVAL_MS);

    return () => clearInterval(interval);
  }, [enabled, load]);

  return {
    conversations,
    isLoading,
    error,
    refresh: load,
  };
};
