import { useCallback, useEffect, useRef, useSyncExternalStore } from "react";
import { ApiError, fetchGameTypes, fetchPlayers, fetchSpaceGames, fetchSpaceMembers } from "../../services/api";
import { cacheGameTypes, cacheGames, cachePlayers, deleteCachedGame, getCachedGameTypes, getCachedGames, getCachedPlayers } from "../../services/db";
import { onOfflineEvent, resolvedId } from "../../services/offline";
import { useNetwork } from "../../context/NetworkContext";
import type { Game, GameType, Player, SpaceMember } from "../../types/api";

/**
 * Données communes d'un espace (joueurs, types, membres, première page de parties), partagées
 * entre son accueil et ses sections : chaque écran ouvert lit le même état au lieu de recharger.
 */
export type SpaceData = {
  players: Player[];
  gameTypes: GameType[];
  members: SpaceMember[];
  /** Première page des parties, sans filtre (accueil, statistiques, recherche hors ligne). */
  recentGames: Game[];
  gamesTotal: number;
  loaded: boolean;
  loading: boolean;
  error: string | null;
};

const EMPTY: SpaceData = {
  players: [],
  gameTypes: [],
  members: [],
  recentGames: [],
  gamesTotal: 0,
  loaded: false,
  loading: false,
  error: null,
};

type Store = {
  state: SpaceData;
  listeners: Set<() => void>;
  inflight: Promise<void> | null;
};

const stores = new Map<number, Store>();

function getStore(spaceId: number): Store {
  let store = stores.get(spaceId);
  if (!store) {
    store = { state: EMPTY, listeners: new Set(), inflight: null };
    stores.set(spaceId, store);
  }
  return store;
}

function setState(spaceId: number, patch: Partial<SpaceData>) {
  const store = getStore(spaceId);
  store.state = { ...store.state, ...patch };
  store.listeners.forEach((listener) => listener());
}

/**
 * Parties créées hors ligne encore en attente (identifiant négatif). Celles déjà envoyées
 * existent désormais sur le serveur : leur copie locale est supprimée (sinon elles apparaîtraient deux fois).
 */
export async function pendingLocalGames(spaceId: number): Promise<Game[]> {
  const locals = (await getCachedGames(spaceId).catch(() => [] as Game[])).filter((g) => g.id < 0);
  const kept: Game[] = [];
  for (const game of locals) {
    if ((await resolvedId(game.id)) !== null) {
      await deleteCachedGame(spaceId, game.id).catch(() => undefined);
    } else {
      kept.push(game);
    }
  }
  return kept;
}

async function loadSpace(token: string, spaceId: number, online: boolean): Promise<void> {
  setState(spaceId, { loading: true });

  if (!online) {
    const [players, gameTypes, games] = await Promise.all([
      getCachedPlayers(spaceId),
      getCachedGameTypes(spaceId),
      getCachedGames(spaceId),
    ]);
    const current = getStore(spaceId).state;
    setState(spaceId, {
      // Le cache vide n'écrase pas ce qui est déjà en mémoire.
      players: players.length > 0 ? players : current.players,
      gameTypes: gameTypes.length > 0 ? gameTypes : current.gameTypes,
      recentGames: games.length > 0 ? games : current.recentGames,
      gamesTotal: games.length > 0 ? games.length : current.gamesTotal,
      loaded: true,
      loading: false,
      error: players.length === 0 && gameTypes.length === 0 && !current.loaded ? "Aucune donnée disponible hors connexion." : null,
    });
    return;
  }

  try {
    const [players, gameTypes, games, members] = await Promise.all([
      fetchPlayers(token, spaceId),
      fetchGameTypes(token, spaceId),
      fetchSpaceGames(token, spaceId, { page: 1 }),
      fetchSpaceMembers(token, spaceId).catch(() => [] as SpaceMember[]),
    ]);
    const locals = await pendingLocalGames(spaceId);
    const recentGames = [...locals, ...games.data];
    void cachePlayers(players, spaceId);
    void cacheGameTypes(gameTypes, spaceId);
    void cacheGames(recentGames, spaceId);
    setState(spaceId, {
      players,
      gameTypes,
      members,
      recentGames,
      gamesTotal: games.total + locals.length,
      loaded: true,
      loading: false,
      error: null,
    });
  } catch (err) {
    const [players, gameTypes, games] = await Promise.all([
      getCachedPlayers(spaceId),
      getCachedGameTypes(spaceId),
      getCachedGames(spaceId),
    ]);
    if (players.length > 0 || gameTypes.length > 0) {
      setState(spaceId, {
        players,
        gameTypes,
        recentGames: games,
        gamesTotal: games.length,
        loaded: true,
        loading: false,
        error: "Données chargées depuis le cache (mode hors connexion).",
      });
    } else {
      setState(spaceId, {
        loaded: true,
        loading: false,
        error: err instanceof ApiError ? err.message : "Impossible de charger cet espace.",
      });
    }
  }
}

export type SpaceDataHandle = SpaceData & {
  /** Recharge tout (après une création, une suppression, un retour sur l'écran). */
  reload: () => Promise<void>;
  /** Modifie l'état local sans appel réseau (partie créée hors connexion). */
  patch: (patch: Partial<SpaceData>) => void;
};

export function useSpaceData(token: string, spaceId: number): SpaceDataHandle {
  const { isOnline } = useNetwork();
  const onlineRef = useRef(isOnline);
  onlineRef.current = isOnline;

  const store = getStore(spaceId);
  const subscribe = useCallback(
    (listener: () => void) => {
      store.listeners.add(listener);
      return () => {
        store.listeners.delete(listener);
      };
    },
    [store]
  );
  const state = useSyncExternalStore(subscribe, () => store.state);

  const reload = useCallback(() => {
    const current = getStore(spaceId);
    if (!current.inflight) {
      current.inflight = loadSpace(token, spaceId, onlineRef.current).finally(() => {
        current.inflight = null;
      });
    }
    return current.inflight;
  }, [spaceId, token]);

  const patch = useCallback((next: Partial<SpaceData>) => setState(spaceId, next), [spaceId]);

  useEffect(() => {
    if (!getStore(spaceId).state.loaded) {
      void reload();
    }
  }, [reload, spaceId]);

  // Actions hors ligne envoyées : parties locales remplacées par les vraies.
  useEffect(
    () =>
      onOfflineEvent((event) => {
        if (event.type === "sync-applied" && event.entries.some((e) => e.context.spaceId === spaceId)) void reload();
      }),
    [reload, spaceId]
  );

  return { ...state, reload, patch };
}

/** Vide le cache mémoire (déconnexion). */
export function clearSpaceData(): void {
  stores.clear();
}
