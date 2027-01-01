import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from "react";
import type { ReactNode } from "react";
import { BackHandler, StyleSheet, View } from "react-native";
import { FULLSCREEN_ROUTES, TAB_ROOTS } from "./routes";
import type { Route, StackKey, TabKey } from "./routes";

type Entry = { key: number; route: Route };

type State = {
  active: StackKey;
  stacks: Record<StackKey, Entry[]>;
};

export type Navigation = {
  /** Onglet ou pile affiché. */
  active: StackKey;
  /** Écran au sommet de la pile active. */
  current: Route;
  /** Empile un écran sur la pile active. */
  push: (route: Route) => void;
  /** Dépile l'écran du sommet ; sans effet à la racine. */
  pop: () => void;
  /** Remplace l'écran du sommet (formulaire validé → écran créé…). */
  replace: (route: Route) => void;
  /** Revient à la racine de l'onglet, ou l'y amène s'il est déjà actif. */
  switchTab: (tab: TabKey) => void;
  /** Ouvre un onglet sur une pile donnée au-dessus de sa racine (notification touchée…). */
  openInTab: (tab: TabKey, routes: Route[]) => void;
  /** Connexion : piles réinitialisées, onglet Accueil. */
  resetSignedIn: () => void;
  /** Déconnexion : pile invitée réinitialisée sur l'écran donné. */
  resetSignedOut: (route?: Route) => void;
  /** La barre d'onglets est-elle visible ? */
  showTabBar: boolean;
};

const NavigationContext = createContext<Navigation | null>(null);
const FocusContext = createContext(true);

let nextKey = 1;
const entry = (route: Route): Entry => ({ key: nextKey++, route });

function freshStacks(guestRoute: Route = { name: "welcome" }): Record<StackKey, Entry[]> {
  return {
    guest: [entry(guestRoute)],
    home: [entry(TAB_ROOTS.home)],
    spaces: [entry(TAB_ROOTS.spaces)],
    notifications: [entry(TAB_ROOTS.notifications)],
    profile: [entry(TAB_ROOTS.profile)],
  };
}

type ProviderProps = {
  signedIn: boolean;
  children: ReactNode;
};

/**
 * Routeur maison : une pile par onglet, conservée quand on change d'onglet, et une pile
 * « invité » hors connexion. Le bouton retour Android dépile, puis ramène à l'Accueil.
 */
export function NavigationProvider({ signedIn, children }: ProviderProps) {
  const [state, setState] = useState<State>(() => ({ active: signedIn ? "home" : "guest", stacks: freshStacks() }));

  const update = useCallback((fn: (stack: Entry[]) => Entry[]) => {
    setState((current) => ({
      ...current,
      stacks: { ...current.stacks, [current.active]: fn(current.stacks[current.active]) },
    }));
  }, []);

  const push = useCallback((route: Route) => update((stack) => [...stack, entry(route)]), [update]);
  const pop = useCallback(() => update((stack) => (stack.length > 1 ? stack.slice(0, -1) : stack)), [update]);
  const replace = useCallback((route: Route) => update((stack) => [...stack.slice(0, -1), entry(route)]), [update]);

  const switchTab = useCallback((tab: TabKey) => {
    setState((current) => {
      if (current.active === tab) {
        // Toucher l'onglet actif ramène à sa racine.
        return { ...current, stacks: { ...current.stacks, [tab]: current.stacks[tab].slice(0, 1) } };
      }
      return { ...current, active: tab };
    });
  }, []);

  const openInTab = useCallback((tab: TabKey, routes: Route[]) => {
    setState((current) => ({
      active: tab,
      stacks: { ...current.stacks, [tab]: [current.stacks[tab][0], ...routes.map(entry)] },
    }));
  }, []);

  const resetSignedIn = useCallback(() => setState({ active: "home", stacks: freshStacks() }), []);
  const resetSignedOut = useCallback((route?: Route) => setState({ active: "guest", stacks: freshStacks(route) }), []);

  // Garde la pile cohérente avec la session (restauration au démarrage, expiration du jeton).
  useEffect(() => {
    setState((current) => {
      if (signedIn && current.active === "guest") {
        return { active: "home", stacks: freshStacks() };
      }
      if (!signedIn && current.active !== "guest") {
        return { active: "guest", stacks: freshStacks() };
      }
      return current;
    });
  }, [signedIn]);

  const stateRef = useRef(state);
  stateRef.current = state;

  useEffect(() => {
    const subscription = BackHandler.addEventListener("hardwareBackPress", () => {
      const { active, stacks } = stateRef.current;
      if (stacks[active].length > 1) {
        pop();
        return true;
      }
      if (active !== "guest" && active !== "home") {
        switchTab("home");
        return true;
      }
      return false;
    });
    return () => subscription.remove();
  }, [pop, switchTab]);

  const activeStack = state.stacks[state.active];
  const current = activeStack[activeStack.length - 1].route;

  const value = useMemo<Navigation>(
    () => ({
      active: state.active,
      current,
      push,
      pop,
      replace,
      switchTab,
      openInTab,
      resetSignedIn,
      resetSignedOut,
      showTabBar: state.active !== "guest" && !FULLSCREEN_ROUTES.has(current.name),
    }),
    [current, openInTab, pop, push, replace, resetSignedIn, resetSignedOut, state.active, switchTab]
  );

  return (
    <NavigationContext.Provider value={value}>
      <StacksContext.Provider value={state}>{children}</StacksContext.Provider>
    </NavigationContext.Provider>
  );
}

const StacksContext = createContext<State | null>(null);

type StacksProps = {
  renderRoute: (route: Route) => ReactNode;
};

/**
 * Affiche toutes les piles : seul le sommet de la pile active est visible, les autres écrans
 * restent montés (état, défilement et saisies conservés au retour).
 */
export function NavigationStacks({ renderRoute }: StacksProps) {
  const state = useContext(StacksContext);
  if (!state) {
    throw new Error("NavigationStacks doit être dans un NavigationProvider");
  }

  const keys = (state.active === "guest" ? ["guest"] : ["home", "spaces", "notifications", "profile"]) as StackKey[];

  return (
    <View style={styles.fill}>
      {keys.flatMap((stackKey) =>
        state.stacks[stackKey].map((item, index, stack) => {
          const focused = stackKey === state.active && index === stack.length - 1;
          return (
            <View key={item.key} style={[styles.fill, !focused && styles.hidden]} pointerEvents={focused ? "auto" : "none"}>
              <FocusContext.Provider value={focused}>{renderRoute(item.route)}</FocusContext.Provider>
            </View>
          );
        })
      )}
    </View>
  );
}

export function useNavigation(): Navigation {
  const context = useContext(NavigationContext);
  if (!context) {
    throw new Error("useNavigation doit être utilisé dans un NavigationProvider");
  }
  return context;
}

/** L'écran qui appelle ce hook est-il celui affiché ? */
export function useIsFocused(): boolean {
  return useContext(FocusContext);
}

/**
 * Rappelle `callback` quand l'écran redevient visible (retour depuis un écran empilé ou
 * changement d'onglet), pas au premier affichage : l'écran charge déjà ses données au montage.
 */
export function useRefocusEffect(callback: () => void): void {
  const focused = useIsFocused();
  const wasFocused = useRef(focused);
  const callbackRef = useRef(callback);
  callbackRef.current = callback;

  useEffect(() => {
    if (focused && !wasFocused.current) {
      callbackRef.current();
    }
    wasFocused.current = focused;
  }, [focused]);
}

/**
 * Intercepte le bouton retour Android pendant que l'écran est visible et que `enabled` est
 * vrai (sous-vue à refermer avant de quitter l'écran). Prioritaire sur le routeur.
 */
export function useBackHandler(handler: () => void, enabled: boolean): void {
  const focused = useIsFocused();
  const handlerRef = useRef(handler);
  handlerRef.current = handler;

  useEffect(() => {
    if (!focused || !enabled) {
      return;
    }
    const subscription = BackHandler.addEventListener("hardwareBackPress", () => {
      handlerRef.current();
      return true;
    });
    return () => subscription.remove();
  }, [enabled, focused]);
}

const styles = StyleSheet.create({
  fill: {
    position: "absolute",
    top: 0,
    right: 0,
    bottom: 0,
    left: 0,
  },
  hidden: {
    display: "none",
  },
});
