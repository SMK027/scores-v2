import { useEffect, useMemo, useState } from "react";
import { IconButton } from "./components/ui";
import { AppState, StyleSheet, View, ActivityIndicator, Platform } from "react-native";
import { Pressable } from "./components/ui/Pressable";
import { Text } from "./components/ui/Typography";
import * as Notifications from "expo-notifications";
import Constants from "expo-constants";
import { StatusBar } from "expo-status-bar";
import * as NavigationBar from "expo-navigation-bar";
import { SafeAreaView } from "react-native-safe-area-context";
import { fetchSpaces, refreshAuthToken, registerDevicePushToken, unregisterDevicePushToken } from "./services/api";
import { pushTarget } from "./services/pushNavigation";
import { registerForPushNotificationsAsync } from "./services/pushNotifications";
import { clearSession, loadSession, saveSession } from "./services/session";
import { loadAuthSession } from "./services/db";
import { GameDetailScreen } from "./screens/GameDetailScreen";
import { CompetitionDetailScreen } from "./screens/CompetitionDetailScreen";
import { CreateGameTypeScreen } from "./screens/CreateGameTypeScreen";
import { CreateSpaceScreen } from "./screens/CreateSpaceScreen";
import { CreatePlayerScreen } from "./screens/CreatePlayerScreen";
import { DashboardScreen } from "./screens/DashboardScreen";
import { LoginScreen } from "./screens/LoginScreen";
import { NotificationsScreen } from "./screens/NotificationsScreen";
import { ProfileScreen } from "./screens/ProfileScreen";
import { RefereeLoginScreen } from "./screens/RefereeLoginScreen";
import { RefereeDashboardScreen } from "./screens/RefereeDashboardScreen";
import { SplashScreen } from "./screens/SplashScreen";
import { SpaceScreen } from "./screens/SpaceScreen";
import { SpacesScreen } from "./screens/SpacesScreen";
import { WelcomeScreen } from "./screens/WelcomeScreen";
import { ThemeProvider, useAppTheme } from "./context/ThemeContext";
import { NotificationProvider, useNotifications } from "./context/NotificationContext";
import { NetworkProvider, useNetwork } from "./context/NetworkContext";
import { SiteStatusProvider, useSiteStatus } from "./context/SiteStatusContext";
import { MaintenanceScreen, SiteBanners } from "./components/SiteBanners";
import type { RefereeSession, Space, User } from "./types/api";

type Route =
  | { name: "welcome" }
  | { name: "login" }
  | { name: "dashboard" }
  | { name: "spaces" }
  | { name: "notifications" }
  | { name: "create-space" }
  | { name: "create-player"; space: Space }
  | { name: "create-game-type"; space: Space }
  | { name: "profile" }
  | { name: "space"; space: Space }
  | { name: "game"; space: Space; gameId: number }
  | { name: "competition"; space: Space; competitionId: number }
  | { name: "referee-login"; space?: Space; competitionId?: number }
  | { name: "referee-dashboard"; refereeToken: string; session: RefereeSession; space?: Space };

const isExpoGo =
  Constants.executionEnvironment === "storeClient" ||
  Constants.appOwnership === "expo";

/** Identifiant du dernier push ouvert : évite de rouvrir le même écran à chaque reconnexion. */
let lastHandledPushId: string | null = null;

if (!isExpoGo) {
  Notifications.setNotificationHandler({
    handleNotification: async () => ({
      shouldShowBanner: true,
      shouldShowList: true,
      shouldPlaySound: false,
      shouldSetBadge: false,
    }),
  });
}

function MobileAppContent() {
  const { theme, preference, resolvedMode, setPreference } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);

  const [token, setToken] = useState<string | null>(null);
  const [user, setUser] = useState<User | null>(null);
  const [route, setRoute] = useState<Route>({ name: "welcome" });
  const [previousRoute, setPreviousRoute] = useState<Route>({ name: "dashboard" });
  const [bootstrapping, setBootstrapping] = useState(true);
  const [showSplash, setShowSplash] = useState(true);
  const [registeredPushToken, setRegisteredPushToken] = useState<string | null>(null);

  const goToSpaces = () => setRoute({ name: "spaces" });
  const goToDashboard = () => setRoute({ name: "dashboard" });

  const logout = () => {
    const currentToken = token;
    const currentPushToken = registeredPushToken;

    setToken(null);
    setUser(null);
    setRoute({ name: "welcome" });
    setRegisteredPushToken(null);
    void clearSession();

    if (currentToken && currentPushToken) {
      void unregisterDevicePushToken(currentToken, currentPushToken).catch(() => undefined);
    }
  };

  useEffect(() => {
    void (async () => {
      if (Platform.OS !== "android") {
        return;
      }

      try {
        await NavigationBar.setVisibilityAsync("hidden");
      } catch {
        // Ignore les erreurs silencieusement selon le device.
      }
    })();
  }, []);

  useEffect(() => {
    const timeout = setTimeout(() => setShowSplash(false), 1500);
    return () => clearTimeout(timeout);
  }, []);

  useEffect(() => {
    const restore = async () => {
      try {
        const persisted = await loadSession();
        if (!persisted) {
          return;
        }

        try {
          const refreshed = await refreshAuthToken(persisted.token);
          setToken(refreshed.token);
          setUser(refreshed.user);
          setRoute({ name: "dashboard" });
          await saveSession(refreshed.token, refreshed.user);
        } catch {
          // Échec réseau : tenter le fallback sur la session SQLite locale
          const cached = await loadAuthSession();
          if (cached && cached.expiresAt > Date.now()) {
            setToken(cached.token);
            setUser(cached.user);
            setRoute({ name: "dashboard" });
          } else {
            // Token expiré ou absent : déconnecter proprement
            await clearSession();
          }
        }
      } catch {
        await clearSession();
      } finally {
        setBootstrapping(false);
      }
    };

    void restore();
  }, []);

  useEffect(() => {
    if (bootstrapping) {
      return;
    }

    const persist = async () => {
      if (token && user) {
        await saveSession(token, user);
      }
    };

    void persist();
  }, [bootstrapping, token, user]);

  useEffect(() => {
    const subscription = AppState.addEventListener("change", (state) => {
      if (state !== "active" || !token) {
        return;
      }

      void (async () => {
        try {
          const refreshed = await refreshAuthToken(token);
          setToken(refreshed.token);
          setUser(refreshed.user);
          await saveSession(refreshed.token, refreshed.user);
        } catch {
          setToken(null);
          setUser(null);
          setRoute({ name: "welcome" });
          await clearSession();
        }
      })();
    });

    return () => subscription.remove();
  }, [token]);

  useEffect(() => {
    if (isExpoGo) {
      return;
    }

    // Push touché : ouvre l'écran correspondant (partie, compétition, espace) ; l'espace est
    // relu dans la liste de l'utilisateur, à défaut l'écran des notifications s'ouvre.
    const openFromPush = (response: Notifications.NotificationResponse) => {
      const responseId = response.notification.request.identifier;
      if (responseId === lastHandledPushId) {
        return;
      }
      lastHandledPushId = responseId;
      const target = pushTarget(response.notification.request.content.data as Record<string, unknown> | undefined);
      if (target.screen === "dashboard" || target.screen === "notifications" || !token) {
        setRoute(target.screen === "dashboard" || !token ? { name: "dashboard" } : { name: "notifications" });
        return;
      }
      void fetchSpaces(token)
        .then(({ spaces }) => {
          const space = spaces.find((item) => item.id === target.spaceId);
          if (!space) {
            setRoute({ name: "notifications" });
          } else if (target.screen === "game") {
            setRoute({ name: "game", space, gameId: target.gameId });
          } else if (target.screen === "competition") {
            setRoute({ name: "competition", space, competitionId: target.competitionId });
          } else {
            setRoute({ name: "space", space });
          }
        })
        .catch(() => setRoute({ name: "notifications" }));
    };

    const responseSubscription = Notifications.addNotificationResponseReceivedListener(openFromPush);
    // Appli lancée en touchant un push : la réponse est relue une fois la session chargée.
    if (token && Platform.OS !== "web") {
      void Notifications.getLastNotificationResponseAsync()
        .then((response) => {
          if (response) {
            openFromPush(response);
          }
        })
        .catch(() => undefined);
    }

    return () => responseSubscription.remove();
  }, [token]);

  useEffect(() => {
    if (!token) {
      return;
    }

    let isMounted = true;

    void (async () => {
      try {
        const pushToken = await registerForPushNotificationsAsync();
        if (!pushToken || !isMounted) {
          return;
        }

        await registerDevicePushToken(token, pushToken, Platform.OS);
        if (isMounted) {
          setRegisteredPushToken(pushToken);
        }
      } catch {
        if (isMounted) {
          setRegisteredPushToken(null);
        }
      }
    })();

    return () => {
      isMounted = false;
    };
  }, [token]);

  if (bootstrapping) {
    return showSplash ? (
      <SafeAreaView style={styles.safeArea}>
        <SplashScreen />
      </SafeAreaView>
    ) : (
      <SafeAreaView style={styles.safeArea}>
        <View style={styles.centered}>
          <ActivityIndicator />
        </View>
      </SafeAreaView>
    );
  }

  if (route.name === "welcome" && showSplash) {
    return (
      <SafeAreaView style={styles.safeArea}>
        <SplashScreen />
      </SafeAreaView>
    );
  }

  return (
    <SiteStatusProvider token={token}>
    <NotificationProvider token={token}>
      <NetworkProvider token={token}>
      <SafeAreaView style={styles.safeArea}>
        <StatusBar hidden style={resolvedMode === "dark" ? "light" : "dark"} />
        <OfflineBanner />
        <SiteBanners />
        <MaintenanceGate
          allow={route.name === "login"}
          onStaffLogin={() => setRoute({ name: "login" })}
        >
        <NotificationBell
          visible={
            !!token &&
            route.name !== "welcome" &&
            route.name !== "login" &&
            route.name !== "notifications" &&
            route.name !== "spaces" &&
            route.name !== "dashboard" &&
            route.name !== "space" &&
            route.name !== "referee-login" &&
            route.name !== "referee-dashboard"
          }
          onPress={() => {
            setPreviousRoute(route);
            setRoute({ name: "notifications" });
          }}
        />
      {route.name === "notifications" && token ? (
        <NotificationsScreen onBack={() => setRoute(previousRoute)} />
      ) : null}

      {route.name === "welcome" ? (
        <WelcomeScreen
          onLoginPress={() => setRoute({ name: "login" })}
          onRefereePress={() => setRoute({ name: "referee-login" })}
        />
      ) : null}

      {route.name === "login" ? (
        <LoginScreen
          onBack={() => setRoute({ name: "welcome" })}
          onLoginSuccess={({ token: authToken, user: authUser }) => {
            setToken(authToken);
            setUser(authUser);
            setRoute({ name: "dashboard" });
            void saveSession(authToken, authUser);
          }}
        />
      ) : null}

      {route.name === "dashboard" && token && user ? (
        <DashboardScreen
          token={token}
          user={user}
          onOpenSpaces={goToSpaces}
          onOpenProfile={() => {
            setPreviousRoute({ name: "dashboard" });
            setRoute({ name: "profile" });
          }}
          onOpenNotifications={() => {
            setPreviousRoute({ name: "dashboard" });
            setRoute({ name: "notifications" });
          }}
          onOpenReferee={() => {
            setPreviousRoute({ name: "dashboard" });
            setRoute({ name: "referee-login" });
          }}
          onLogout={logout}
        />
      ) : null}

      {route.name === "spaces" && token && user ? (
        <SpacesScreen
          token={token}
          user={user}
          onSelectSpace={(space) => setRoute({ name: "space", space })}
          onLogout={logout}
          onOpenDashboard={goToDashboard}
          onOpenProfile={() => {
            setPreviousRoute({ name: "spaces" });
            setRoute({ name: "profile" });
          }}
          onOpenCreateSpace={() => setRoute({ name: "create-space" })}
          onOpenNotifications={() => {
            setPreviousRoute(route);
            setRoute({ name: "notifications" });
          }}
        />
      ) : null}

      {route.name === "create-space" && token ? (
        <CreateSpaceScreen
          token={token}
          onBack={() => setRoute({ name: "spaces" })}
          onCreated={() => setRoute({ name: "spaces" })}
        />
      ) : null}

      {route.name === "profile" && token && user ? (
        <ProfileScreen
          token={token}
          fallbackUser={user}
          onBack={() => setRoute(previousRoute)}
          themePreference={preference}
          resolvedTheme={resolvedMode}
          onThemePreferenceChange={setPreference}
        />
      ) : null}

      {route.name === "space" && token && user ? (
        <SpaceScreen
          token={token}
          user={user}
          space={route.space}
          onBack={goToSpaces}
          onOpenProfile={() => {
            setPreviousRoute({ name: "space", space: route.space });
            setRoute({ name: "profile" });
          }}
          onOpenNotifications={() => {
            setPreviousRoute({ name: "space", space: route.space });
            setRoute({ name: "notifications" });
          }}
          onOpenGame={(gameId) => setRoute({ name: "game", space: route.space, gameId })}
          onOpenCompetition={(competitionId) =>
            setRoute({ name: "competition", space: route.space, competitionId })
          }
          onOpenCreatePlayer={() => setRoute({ name: "create-player", space: route.space })}
          onOpenCreateGameType={() => setRoute({ name: "create-game-type", space: route.space })}
        />
      ) : null}

      {route.name === "create-player" && token ? (
        <CreatePlayerScreen
          token={token}
          space={route.space}
          onBack={() => setRoute({ name: "space", space: route.space })}
          onCreated={() => setRoute({ name: "space", space: route.space })}
        />
      ) : null}

      {route.name === "create-game-type" && token ? (
        <CreateGameTypeScreen
          token={token}
          space={route.space}
          onBack={() => setRoute({ name: "space", space: route.space })}
          onCreated={() => setRoute({ name: "space", space: route.space })}
        />
      ) : null}

      {route.name === "game" && token && user ? (
        <GameDetailScreen
          token={token}
          user={user}
          space={route.space}
          gameId={route.gameId}
          onBack={() => setRoute({ name: "space", space: route.space })}
        />
      ) : null}

      {route.name === "competition" && token ? (
        <CompetitionDetailScreen
          token={token}
          space={route.space}
          competitionId={route.competitionId}
          onBack={() => setRoute({ name: "space", space: route.space })}
          onOpenReferee={(competitionId) =>
            setRoute({ name: "referee-login", space: route.space, competitionId })
          }
        />
      ) : null}

      {route.name === "referee-login" ? (
        <RefereeLoginScreen
          token={token}
          initialCompetitionId={route.competitionId}
          onLogin={(refereeToken, session) =>
            setRoute({ name: "referee-dashboard", refereeToken, session, space: route.space })
          }
          onBack={() =>
            route.space
              ? setRoute({ name: "space", space: route.space })
              : setRoute(previousRoute)
          }
        />
      ) : null}

      {route.name === "referee-dashboard" ? (
        <RefereeDashboardScreen
          refereeToken={route.refereeToken}
          session={route.session}
          onClose={() =>
            route.space
              ? setRoute({ name: "space", space: route.space })
              : setRoute(previousRoute)
          }
        />
      ) : null}
        </MaintenanceGate>
    </SafeAreaView>
    </NetworkProvider>
    </NotificationProvider>
    </SiteStatusProvider>
  );
}

/** Pendant une maintenance, remplace l'application par l'écran dédié (le staff et la connexion passent). */
function MaintenanceGate({ allow, onStaffLogin, children }: { allow: boolean; onStaffLogin: () => void; children: React.ReactNode }) {
  const { maintenance, isStaff } = useSiteStatus();

  if (maintenance?.active && !isStaff && !allow) {
    return <MaintenanceScreen onStaffLogin={onStaffLogin} />;
  }

  return <>{children}</>;
}

/** Bannière hors connexion avec compteur d'actions en attente */
function OfflineBanner() {
  const { theme } = useAppTheme();
  const { isOnline, queueLength, isSyncing } = useNetwork();

  // En ligne, sync terminée, file vide → rien à afficher
  if (isOnline && !isSyncing && queueLength === 0) return null;

  let message: string;
  let bgColor: string;
  let fgColor: string;

  if (!isOnline) {
    bgColor = theme.colors.warningSoft;
    fgColor = theme.colors.warning;
    message = queueLength > 0
      ? `Hors connexion · ${queueLength} action${queueLength > 1 ? "s" : ""} en attente`
      : "Hors connexion";
  } else if (isSyncing) {
    bgColor = theme.colors.successSoft;
    fgColor = theme.colors.success;
    message = `Reconnecté — synchronisation en cours…`;
  } else {
    // En ligne, sync terminée, mais file non vide → les actions ont échoué
    bgColor = theme.colors.warningSoft;
    fgColor = theme.colors.warning;
    message = `${queueLength} action${queueLength > 1 ? "s" : ""} en attente · nouvelle tentative dans 30s`;
  }

  return (
    <View
      accessibilityRole="alert"
      style={{ backgroundColor: bgColor, paddingVertical: 6, paddingHorizontal: 12, alignItems: "center", borderBottomWidth: 1, borderBottomColor: theme.colors.border }}
    >
      <Text style={{ color: fgColor, fontSize: 12, fontFamily: theme.font.family.semibold }}>
        {message}
      </Text>
    </View>
  );
}

/** Bouton cloche flottant avec badge non-lu */
function NotificationBell({ onPress, visible }: { onPress: () => void; visible: boolean }) {
  const { theme } = useAppTheme();
  const { unreadCount } = useNotifications();

  if (!visible) return null;

  return (
    <IconButton
      icon="notifications-outline"
      label="Notifications"
      badge={unreadCount}
      onPress={onPress}
      style={{ position: "absolute", top: 14, right: 14, zIndex: 50, ...theme.shadow.card }}
    />
  );
}

export function MobileApp() {
  return (
    <ThemeProvider>
      <MobileAppContent />
    </ThemeProvider>
  );
}

const createStyles = (theme: ReturnType<typeof useAppTheme>["theme"]) =>
  StyleSheet.create({
    safeArea: {
      flex: 1,
      backgroundColor: theme.colors.background,
    },
    centered: {
      flex: 1,
      alignItems: "center",
      justifyContent: "center",
    },
  });
