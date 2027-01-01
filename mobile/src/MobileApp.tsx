import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { AppState, StyleSheet, View, ActivityIndicator, Platform } from "react-native";
import { Text } from "./components/ui/Typography";
import * as Notifications from "expo-notifications";
import Constants from "expo-constants";
import { StatusBar } from "expo-status-bar";
import * as NavigationBar from "expo-navigation-bar";
import { SafeAreaView } from "react-native-safe-area-context";
import { refreshAuthToken, registerDevicePushToken, unregisterDevicePushToken } from "./services/api";
import { pushTarget } from "./services/pushNavigation";
import { registerForPushNotificationsAsync } from "./services/pushNotifications";
import { clearSession, loadSession, saveSession } from "./services/session";
import { loadAuthSession } from "./services/db";
import { NavigationProvider, NavigationStacks, useNavigation } from "./navigation/Navigator";
import { openTarget } from "./navigation/openTarget";
import type { Route } from "./navigation/routes";
import { TabBar } from "./navigation/TabBar";
import { GameDetailScreen } from "./screens/GameDetailScreen";
import { CompetitionDetailScreen } from "./screens/CompetitionDetailScreen";
import { CreateGameTypeScreen } from "./screens/CreateGameTypeScreen";
import { CreateSpaceScreen } from "./screens/CreateSpaceScreen";
import { CreatePlayerScreen } from "./screens/CreatePlayerScreen";
import { HomeScreen } from "./screens/HomeScreen";
import { LoginScreen } from "./screens/LoginScreen";
import { NotificationsScreen } from "./screens/NotificationsScreen";
import { BracketScreen } from "./screens/BracketScreen";
import { GlobalSearchScreen } from "./screens/GlobalSearchScreen";
import { ModerationScreen } from "./screens/ModerationScreen";
import { ModerationTicketScreen } from "./screens/ModerationTicketScreen";
import { SecurityScreen } from "./screens/SecurityScreen";
import { ProfileScreen } from "./screens/ProfileScreen";
import { RefereeLoginScreen } from "./screens/RefereeLoginScreen";
import { RefereeDashboardScreen } from "./screens/referee/RefereeDashboardScreen";
import { SplashScreen } from "./screens/SplashScreen";
import { SpaceHomeScreen } from "./screens/space/SpaceHomeScreen";
import { SpaceSectionScreen } from "./screens/space/SpaceSectionScreen";
import { clearSpaceData } from "./screens/space/useSpaceData";
import { SpacesScreen } from "./screens/SpacesScreen";
import { WelcomeScreen } from "./screens/WelcomeScreen";
import { ThemeProvider, useAppTheme } from "./context/ThemeContext";
import { NotificationProvider } from "./context/NotificationContext";
import { NetworkProvider, useNetwork } from "./context/NetworkContext";
import { SiteStatusProvider, useSiteStatus } from "./context/SiteStatusContext";
import { MaintenanceScreen, SiteBanners } from "./components/SiteBanners";
import type { User } from "./types/api";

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
  const { theme, resolvedMode } = useAppTheme();
  const styles = useMemo(() => createStyles(theme), [theme]);

  const [token, setToken] = useState<string | null>(null);
  const [user, setUser] = useState<User | null>(null);
  const [bootstrapping, setBootstrapping] = useState(true);
  const [showSplash, setShowSplash] = useState(true);
  const [registeredPushToken, setRegisteredPushToken] = useState<string | null>(null);

  const signOut = useCallback(() => {
    setToken(null);
    setUser(null);
    setRegisteredPushToken(null);
    clearSpaceData();
    void clearSession();
  }, []);

  const logout = () => {
    const currentToken = token;
    const currentPushToken = registeredPushToken;
    signOut();
    if (currentToken && currentPushToken) {
      void unregisterDevicePushToken(currentToken, currentPushToken).catch(() => undefined);
    }
  };

  useEffect(() => {
    if (Platform.OS !== "android") {
      return;
    }
    // Barre de navigation système masquée : la barre d'onglets de l'appli la remplace.
    void NavigationBar.setVisibilityAsync("hidden").catch(() => undefined);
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
          await saveSession(refreshed.token, refreshed.user);
        } catch {
          // Échec réseau : session SQLite locale tant qu'elle n'a pas expiré.
          const cached = await loadAuthSession();
          if (cached && cached.expiresAt > Date.now()) {
            setToken(cached.token);
            setUser(cached.user);
          } else {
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
    if (!bootstrapping && token && user) {
      void saveSession(token, user);
    }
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
          signOut();
        }
      })();
    });

    return () => subscription.remove();
  }, [signOut, token]);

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

  if (bootstrapping || showSplash) {
    return (
      <SafeAreaView style={styles.safeArea}>
        {showSplash ? (
          <SplashScreen />
        ) : (
          <View style={styles.centered}>
            <ActivityIndicator color={theme.colors.primary} />
          </View>
        )}
      </SafeAreaView>
    );
  }

  const signedIn = !!token && !!user;

  return (
    <SiteStatusProvider token={token}>
      <NotificationProvider token={token}>
        <NetworkProvider token={token}>
          <NavigationProvider signedIn={signedIn}>
            <SafeAreaView style={styles.safeArea}>
              <StatusBar hidden style={resolvedMode === "dark" ? "light" : "dark"} />
              <OfflineBanner />
              <SiteBanners />
              {signedIn ? <PushRouter token={token} /> : null}
              <AppBody
                token={token}
                user={user}
                onLogout={logout}
                onLoginSuccess={(authToken, authUser) => {
                  setToken(authToken);
                  setUser(authUser);
                  void saveSession(authToken, authUser);
                }}
              />
            </SafeAreaView>
          </NavigationProvider>
        </NetworkProvider>
      </NotificationProvider>
    </SiteStatusProvider>
  );
}

type BodyProps = {
  token: string | null;
  user: User | null;
  onLogout: () => void;
  onLoginSuccess: (token: string, user: User) => void;
};

/** Piles d'écrans et barre d'onglets, derrière l'écran de maintenance si besoin. */
function AppBody({ token, user, onLogout, onLoginSuccess }: BodyProps) {
  const nav = useNavigation();

  const renderRoute = (route: Route) => {
    switch (route.name) {
      case "welcome":
        return <WelcomeScreen onLoginPress={() => nav.push({ name: "login" })} onRefereePress={() => nav.push({ name: "referee-login" })} />;
      case "login":
        return <LoginScreen onBack={nav.pop} onLoginSuccess={({ token: t, user: u }) => onLoginSuccess(t, u)} />;
      case "referee-login":
        return (
          <RefereeLoginScreen
            token={token}
            initialCompetitionId={route.competitionId}
            onLogin={(refereeToken, session) => nav.replace({ name: "referee-dashboard", refereeToken, session })}
            onBack={nav.pop}
          />
        );
      case "referee-dashboard":
        return <RefereeDashboardScreen refereeToken={route.refereeToken} session={route.session} onClose={nav.pop} />;
    }

    if (!token || !user) {
      return null;
    }

    switch (route.name) {
      case "home":
        return <HomeScreen token={token} user={user} />;
      case "spaces":
        return <SpacesScreen token={token} user={user} />;
      case "notifications":
        return <NotificationsScreen token={token} />;
      case "profile":
        return <ProfileScreen token={token} fallbackUser={user} onLogout={onLogout} />;
      case "create-space":
        return <CreateSpaceScreen token={token} onBack={nav.pop} onCreated={(space) => nav.replace({ name: "space", space })} />;
      case "space":
        return <SpaceHomeScreen token={token} user={user} space={route.space} />;
      case "space-section":
        return <SpaceSectionScreen token={token} user={user} space={route.space} section={route.section} highlightId={route.highlightId} />;
      case "create-player":
        return <CreatePlayerScreen token={token} space={route.space} onBack={nav.pop} onCreated={nav.pop} />;
      case "create-game-type":
        return <CreateGameTypeScreen token={token} space={route.space} onBack={nav.pop} onCreated={nav.pop} />;
      case "game":
        return <GameDetailScreen token={token} user={user} space={route.space} gameId={route.gameId} onBack={nav.pop} />;
      case "competition":
        return (
          <CompetitionDetailScreen
            token={token}
            space={route.space}
            competitionId={route.competitionId}
            onBack={nav.pop}
            onOpenReferee={(competitionId) => nav.push({ name: "referee-login", competitionId })}
          />
        );
      case "bracket":
        return <BracketScreen token={token} space={route.space} competitionId={route.competitionId} competitionName={route.competitionName} />;
      case "global-search":
        return <GlobalSearchScreen token={token} />;
      case "security":
        return <SecurityScreen token={token} />;
      case "moderation":
        return <ModerationScreen token={token} />;
      case "moderation-ticket":
        return <ModerationTicketScreen token={token} ticketId={route.ticketId} userId={user.id} />;
      default:
        return null;
    }
  };

  return (
    <MaintenanceGate allow={nav.current.name === "login"} onStaffLogin={() => nav.resetSignedOut({ name: "login" })}>
      <View style={{ flex: 1 }}>
        <NavigationStacks renderRoute={renderRoute} />
      </View>
      <TabBar />
    </MaintenanceGate>
  );
}

/** Notification push touchée : ouvre l'écran correspondant (partie, compétition, espace). */
function PushRouter({ token }: { token: string }) {
  const nav = useNavigation();
  const navRef = useRef(nav);
  navRef.current = nav;

  useEffect(() => {
    if (isExpoGo) {
      return;
    }

    const openFromPush = (response: Notifications.NotificationResponse) => {
      const responseId = response.notification.request.identifier;
      if (responseId === lastHandledPushId) {
        return;
      }
      lastHandledPushId = responseId;
      const target = pushTarget(response.notification.request.content.data as Record<string, unknown> | undefined);
      void openTarget(navRef.current, token, target)
        .then((opened) => {
          if (!opened) navRef.current.switchTab("notifications");
        })
        .catch(() => navRef.current.switchTab("notifications"));
    };

    const subscription = Notifications.addNotificationResponseReceivedListener(openFromPush);
    // Appli lancée en touchant un push : la réponse est relue une fois la session chargée.
    if (Platform.OS !== "web") {
      void Notifications.getLastNotificationResponseAsync()
        .then((response) => {
          if (response) {
            openFromPush(response);
          }
        })
        .catch(() => undefined);
    }

    return () => subscription.remove();
  }, [token]);

  return null;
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
