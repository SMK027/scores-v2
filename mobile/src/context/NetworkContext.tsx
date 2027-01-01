/**
 * NetworkContext — état de la connexion et synchronisation de la file d'attente hors connexion.
 *
 * Portées synchronisées : le compte connecté (user:{id}) et les sessions d'arbitrage ouvertes sur
 * cet appareil (referee:{session}). Les actions d'un autre compte restent en attente jusqu'à sa
 * prochaine connexion : elles ne partent jamais sous un autre compte.
 */

import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from "react";
import NetInfo, { type NetInfoState } from "@react-native-community/netinfo";
import { countSyncEntries, listRefereeTokens, listSyncEntries } from "../services/db";
import { onOfflineEvent, setOnlineState, setSyncRequester, tokenExpiry, tokenScope } from "../services/offline";
import { migrateLegacyQueue, syncScope } from "../services/sync";

type NetworkContextValue = {
  isOnline: boolean;
  /** Actions en attente d'envoi. */
  queueLength: number;
  /** Actions refusées par le serveur, à réessayer ou supprimer. */
  failedCount: number;
  isSyncing: boolean;
  lastSyncError: string | null;
  lastSyncAt: number | null;
  /** Une portée attend une reconnexion (jeton refusé). */
  authRequired: boolean;
  /** Date des plus anciennes données affichées depuis le cache, tant que le réseau manque. */
  staleSince: number | null;
  /** Portées visibles sur cet appareil pour le compte connecté. */
  scopes: string[];
  /** Fin de validité de la session du compte (utilisable hors ligne jusque-là). */
  sessionExpiresAt: number | null;
  syncNow: () => Promise<void>;
  refreshQueueLength: () => Promise<void>;
};

const NetworkContext = createContext<NetworkContextValue>({
  isOnline: true,
  queueLength: 0,
  failedCount: 0,
  isSyncing: false,
  lastSyncError: null,
  lastSyncAt: null,
  authRequired: false,
  staleSince: null,
  scopes: [],
  sessionExpiresAt: null,
  syncNow: async () => {},
  refreshQueueLength: async () => {},
});

const RETRY_MS = 30_000;

export function NetworkProvider({ children, token }: { children: React.ReactNode; token: string | null }) {
  const [isOnline, setIsOnline] = useState(true);
  const [counts, setCounts] = useState({ pending: 0, failed: 0 });
  const [isSyncing, setIsSyncing] = useState(false);
  const [lastSyncError, setLastSyncError] = useState<string | null>(null);
  const [lastSyncAt, setLastSyncAt] = useState<number | null>(null);
  const [authScopes, setAuthScopes] = useState<string[]>([]);
  const [staleSince, setStaleSince] = useState<number | null>(null);
  const [scopes, setScopes] = useState<string[]>([]);

  const userScope = tokenScope(token);
  const tokenRef = useRef<string | null>(token);
  const onlineRef = useRef(true);
  const syncingRef = useRef(false);
  const againRef = useRef(false);
  useEffect(() => {
    tokenRef.current = token;
    // Changement de compte : la date des données en cache ne concerne plus l'écran affiché.
    setStaleSince(null);
  }, [token]);

  /** Jetons utilisables, par portée : compte connecté + sessions d'arbitrage enregistrées. */
  const tokensByScope = useCallback(async (): Promise<Map<string, string>> => {
    const map = new Map<string, string>();
    const current = tokenRef.current;
    const scope = tokenScope(current);
    if (current && scope) map.set(scope, current);
    for (const t of await listRefereeTokens().catch(() => [])) map.set(t.scope, t.token);
    return map;
  }, []);

  const refreshQueueLength = useCallback(async () => {
    const map = await tokensByScope();
    const visible = Array.from(map.keys());
    setScopes(visible);
    setCounts(await countSyncEntries(visible).catch(() => ({ pending: 0, failed: 0 })));
  }, [tokensByScope]);

  const syncNow = useCallback(async () => {
    if (syncingRef.current) {
      againRef.current = true;
      return;
    }
    syncingRef.current = true;
    setIsSyncing(true);
    try {
      do {
        againRef.current = false;
        const map = await tokensByScope();
        const pending = await listSyncEntries(Array.from(map.keys()), "pending");
        const pendingScopes = Array.from(new Set(pending.map((e) => e.scope)));
        if (pendingScopes.length === 0) {
          setLastSyncError(null);
          break;
        }
        const errors: string[] = [];
        const needAuth: string[] = [];
        for (const scope of pendingScopes) {
          const scopeToken = map.get(scope);
          if (!scopeToken) continue;
          const outcome = await syncScope(scope, scopeToken);
          if (outcome.stoppedReason) errors.push(outcome.stoppedReason);
          if (outcome.authRequired) needAuth.push(scope);
        }
        setAuthScopes(needAuth);
        setLastSyncError(errors[0] ?? null);
        setLastSyncAt(Date.now());
        if (errors.length > 0) break;
      } while (againRef.current);
    } finally {
      syncingRef.current = false;
      setIsSyncing(false);
      await refreshQueueLength();
    }
  }, [refreshQueueLength, tokensByScope]);

  const syncNowRef = useRef(syncNow);
  useEffect(() => {
    syncNowRef.current = syncNow;
  }, [syncNow]);

  // Changement de compte : reprise de l'ancienne file, décompte, synchronisation.
  useEffect(() => {
    setAuthScopes([]);
    void (async () => {
      if (userScope) await migrateLegacyQueue(userScope).catch(() => undefined);
      await refreshQueueLength();
      if (onlineRef.current) void syncNowRef.current();
    })();
  }, [userScope, refreshQueueLength]);

  useEffect(() => {
    let timer: ReturnType<typeof setTimeout> | null = null;
    // Demande de synchronisation (nouvelle action en file) : regroupée sur 400 ms.
    setSyncRequester(() => {
      if (timer) clearTimeout(timer);
      timer = setTimeout(() => {
        if (onlineRef.current) void syncNowRef.current();
      }, 400);
    });
    const off = onOfflineEvent((event) => {
      if (event.type === "queue-changed") void refreshQueueLength();
      else if (event.type === "cache-served") setStaleSince((prev) => (prev === null ? event.cachedAt : Math.min(prev, event.cachedAt)));
      else if (event.type === "network-ok") setStaleSince(null);
    });
    return () => {
      if (timer) clearTimeout(timer);
      setSyncRequester(null);
      off();
    };
  }, [refreshQueueLength]);

  useEffect(() => {
    const apply = (state: NetInfoState) => {
      const online = state.isConnected === true && state.isInternetReachable !== false;
      const wasOnline = onlineRef.current;
      onlineRef.current = online;
      setOnlineState(online);
      setIsOnline(online);
      if (online && !wasOnline) void syncNowRef.current();
    };
    const unsubscribe = NetInfo.addEventListener(apply);
    void NetInfo.fetch().then(apply);

    // Nouvel essai périodique tant que des actions attendent.
    const retry = setInterval(() => {
      if (onlineRef.current && !syncingRef.current) void syncNowRef.current();
    }, RETRY_MS);

    return () => {
      unsubscribe();
      clearInterval(retry);
    };
  }, []);

  const value = useMemo<NetworkContextValue>(
    () => ({
      isOnline,
      queueLength: counts.pending,
      failedCount: counts.failed,
      isSyncing,
      lastSyncError,
      lastSyncAt,
      authRequired: authScopes.length > 0,
      staleSince,
      scopes,
      sessionExpiresAt: token ? tokenExpiry(token) : null,
      syncNow,
      refreshQueueLength,
    }),
    [isOnline, counts, isSyncing, lastSyncError, lastSyncAt, authScopes, staleSince, scopes, token, syncNow, refreshQueueLength]
  );

  return <NetworkContext.Provider value={value}>{children}</NetworkContext.Provider>;
}

export function useNetwork() {
  return useContext(NetworkContext);
}
