/**
 * SiteStatusContext — état global du site lu sur GET /api/site-status
 *
 * Expose :
 *  - maintenance : mode maintenance (actif, programmé, message, retour estimé)
 *  - announcements : bandeaux d'annonce visibles, sans ceux que l'utilisateur a masqués
 *  - isStaff : le staff garde l'accès pendant la maintenance et aux fonctionnalités désactivées
 *  - isFeatureEnabled(key) : fonctionnalité activée (vrai par défaut si l'état est inconnu)
 *  - dismissAnnouncement(key), refresh()
 *
 * Rafraîchi au démarrage, au changement de compte, au retour au premier plan, toutes les
 * 5 minutes, et dès qu'une requête de l'API répond « maintenance ».
 */

import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from "react";
import { AppState } from "react-native";
import AsyncStorage from "@react-native-async-storage/async-storage";
import { fetchSiteStatus, onMaintenanceResponse } from "../services/api";
import type { MaintenanceState, SiteAnnouncement, SiteFeature, SiteStatus } from "../types/api";

const REFRESH_INTERVAL_MS = 5 * 60 * 1000;
const DISMISSED_KEY = "scores.mobile.dismissedBanners.v1";

type SiteStatusContextValue = {
  maintenance: MaintenanceState | null;
  announcements: SiteAnnouncement[];
  isStaff: boolean;
  isFeatureEnabled: (feature: SiteFeature) => boolean;
  dismissAnnouncement: (dismissKey: string) => void;
  refresh: () => Promise<void>;
};

const SiteStatusContext = createContext<SiteStatusContextValue>({
  maintenance: null,
  announcements: [],
  isStaff: false,
  isFeatureEnabled: () => true,
  dismissAnnouncement: () => {},
  refresh: async () => {},
});

export function SiteStatusProvider({ children, token }: { children: React.ReactNode; token: string | null }) {
  const [status, setStatus] = useState<SiteStatus | null>(null);
  const [dismissed, setDismissed] = useState<string[]>([]);
  const tokenRef = useRef(token);
  tokenRef.current = token;

  const refresh = useCallback(async () => {
    try {
      setStatus(await fetchSiteStatus(tokenRef.current));
    } catch {
      // Hors connexion ou serveur injoignable : on garde le dernier état connu.
    }
  }, []);

  useEffect(() => {
    void AsyncStorage.getItem(DISMISSED_KEY).then((raw) => {
      try {
        const parsed = raw ? (JSON.parse(raw) as unknown) : [];
        if (Array.isArray(parsed)) setDismissed(parsed.filter((k): k is string => typeof k === "string"));
      } catch {
        // Valeur corrompue : ignorée.
      }
    });
  }, []);

  useEffect(() => {
    void refresh();
  }, [refresh, token]);

  useEffect(() => {
    const interval = setInterval(() => void refresh(), REFRESH_INTERVAL_MS);
    const appState = AppState.addEventListener("change", (state) => {
      if (state === "active") void refresh();
    });
    const unsubscribe = onMaintenanceResponse(() => void refresh());

    return () => {
      clearInterval(interval);
      appState.remove();
      unsubscribe();
    };
  }, [refresh]);

  const dismissAnnouncement = useCallback((dismissKey: string) => {
    setDismissed((previous) => {
      const next = [...previous.filter((k) => k !== dismissKey), dismissKey].slice(-50);
      void AsyncStorage.setItem(DISMISSED_KEY, JSON.stringify(next)).catch(() => undefined);
      return next;
    });
  }, []);

  const value = useMemo<SiteStatusContextValue>(() => {
    const features = status?.features ?? {};
    return {
      maintenance: status?.maintenance ?? null,
      announcements: (status?.announcements ?? []).filter((a) => !a.dismissible || !dismissed.includes(a.dismiss_key)),
      isStaff: status?.is_staff ?? false,
      isFeatureEnabled: (feature) => features[feature] !== false,
      dismissAnnouncement,
      refresh,
    };
  }, [status, dismissed, dismissAnnouncement, refresh]);

  return <SiteStatusContext.Provider value={value}>{children}</SiteStatusContext.Provider>;
}

export function useSiteStatus(): SiteStatusContextValue {
  return useContext(SiteStatusContext);
}
