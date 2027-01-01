import { useCallback, useEffect, useState } from "react";
import { ApiError, fetchCompetitions } from "../../services/api";
import type { Competition } from "../../types/api";

/** Relances automatiques après un échec de chargement des compétitions, puis bouton « Réessayer ». */
const AUTO_RETRIES = 3;
const RETRY_DELAYS_MS = [1000, 3000];

export function useCompetitions(token: string, spaceId: number, enabled: boolean) {
  const [competitions, setCompetitions] = useState<Competition[]>([]);
  const [loading, setLoading] = useState(false);
  const [loaded, setLoaded] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [failures, setFailures] = useState(0);

  const load = useCallback(async () => {
    try {
      setError(null);
      setLoading(true);
      setCompetitions(await fetchCompetitions(token, spaceId));
      setLoaded(true);
      setFailures(0);
    } catch (err) {
      setFailures((count) => count + 1);
      setError(err instanceof ApiError ? err.message : "Impossible de charger les compétitions.");
    } finally {
      setLoading(false);
    }
  }, [spaceId, token]);

  useEffect(() => {
    if (!enabled || loaded || loading || failures >= AUTO_RETRIES) {
      return;
    }
    if (failures === 0) {
      void load();
      return;
    }
    const timer = setTimeout(() => void load(), RETRY_DELAYS_MS[failures - 1]);
    return () => clearTimeout(timer);
  }, [enabled, failures, load, loaded, loading]);

  const retry = useCallback(() => {
    setFailures(0);
    void load();
  }, [load]);

  return {
    competitions,
    loading,
    loaded,
    error,
    /** Les relances automatiques sont épuisées : proposer « Réessayer ». */
    canRetry: failures >= AUTO_RETRIES && !loading,
    retry,
    reload: load,
  };
}
