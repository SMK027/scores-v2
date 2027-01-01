import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { AppState, StyleSheet, View, ActivityIndicator, Platform } from "react-native";
import { Text } from "./components/ui/Typography";
import * as Notifications from "expo-notifications";
import Constants from "expo-constants";
import { StatusBar } from "expo-status-bar";
import * as NavigationBar from "expo-navigation-bar";
import { SafeAreaView } from "react-native-safe-area-context";
import { ApiError, refreshAuthToken, registerDevicePushToken, unregisterDevicePushToken } from "./services/api";
import { pushTarget } from "./services/pushNavigation";
import { registerForPushNotificationsAsync } from "./services/pushNotifications";
import { clearSession, loadSession, saveSession } from "./services/session";
import { clearUserCaches, countSyncEntries, loadAuthSession } from "./services/db";
import { tokenScope } from "./services/offline";
import { useConfirm } from "./hooks/useConfirm";
import { Icon } from "./components/ui/Icon";
import { Pressable } from "./components/ui/Pressable";
import { SyncScreen, formatStamp } from "./screens/SyncScreen";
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

  const { confirm, dialog } = useConfirm();

  const signOut = useCallback((previousToken: string | null) => {
    setToken(null);
    setUser(null);
    setRegisteredPushToken(null);
    clearSpaceData();
    // Les données d'espace en cache partent ; la file d'attente reste liée au compte.
    void clearUserCaches(tokenScope(previousToken)).catch(() => undefined);
    void clearSession();
  }, []);

  const logout = () => {
    const currentToken = token;
    const currentPushToken = registeredPushToken;
    const doLogout = () => {
      signOut(currentToken);
      if (currentToken && currentPushToken) {
        void unregisterDevicePushToken(currentToken, currentPushToken).catch(() => undefined);
      }
    };
    void (async () => {
      const scope = tokenScope(currentToken);
      const counts = scope ? await countSyncEntries([scope]).catch(() => ({ pending: 0, failed: 0 })) : { pending: 0, failed: 0 };
      const waiting = counts.pending + counts.failed;
      if (waiting === 0) {
        confirm("Se déconnecter ?", "Voulez-vous vraiment vous déconnecter de l'application ?", doLogout, {
          confirmText: "Déconnexion",
          destructive: true,
        });
        return;
      }
      confirm(
        "Se déconnecter ?",
        `${waiting} action${waiting > 1 ? "s" : ""} en attente ${waiting > 1 ? "ne sont" : "n'est"} pas encore envoyée${waiting > 1 ? "s" : ""}. ` +
          (waiting > 1
            ? "Elles restent enregistrées sur ce téléphone et partiront"
            : "Elle reste enregistrée sur ce téléphone et partira") +
          " à votre prochaine connexion avec ce compte, jamais sous un autre compte.",
        doLogout,
        { confirmText: "Se déconnecter", destructive: true }
      );
    })();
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
        } catch (err) {
          // Échec réseau : session SQLite locale tant qu'elle n'a pas expiré. Jeton refusé : déconnexion.
          const cached = err instanceof ApiError && err.status === 401 ? null : await loadAuthSession();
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
        } catch (err) {
          // Hors connexion, on garde la session : seul un refus explicite du serveur déconnecte.
          if (err instanceof ApiError && err.status === 401) signOut(token);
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
              {dialog}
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
      case "sync":
        return <SyncScreen />;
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

/** Bandeau de synchronisation : hors connexion, envois en attente, échecs. Touché : page Synchronisation. */
function OfflineBanner() {
  const { theme } = useAppTheme();
  const nav = useNavigation();
  const { isOnline, queueLength, failedCount, isSyncing, staleSince, sessionExpiresAt } = useNetwork();

  const plural = (n: number, word: string) => `${n} ${word}${n > 1 ? "s" : ""}`;
  const parts: string[] = [];
  let tone: "warning" | "success" | "danger" = "warning";

  if (!isOnline) {
    parts.push("Hors connexion");
    if (queueLength > 0) parts.push(`${plural(queueLength, "action")} en attente`);
    if (staleSince) parts.push(`données du ${formatStamp(staleSince)}`);
    if (sessionExpiresAt !== null && sessionExpiresAt - Date.now() < 48 * 3600_000) parts.push(`session valable jusqu'au ${formatStamp(sessionExpiresAt)}`);
  } else if (isSyncing) {
    tone = "success";
    parts.push("Synchronisation en cours…");
  } else if (queueLength > 0) {
    parts.push(`${plural(queueLength, "action")} en attente · nouvel essai automatique`);
  } else if (staleSince) {
    parts.push(`Serveur injoignable · données du ${formatStamp(staleSince)}`);
  }
  if (failedCount > 0 && !isSyncing) {
    if (isOnline && parts.length === 0) tone = "danger";
    parts.push(`${plural(failedCount, "échec")} à traiter`);
  }

  if (parts.length === 0) return null;

  const fg = tone === "success" ? theme.colors.success : tone === "danger" ? theme.colors.danger : theme.colors.warning;
  const bg = tone === "success" ? theme.colors.successSoft : tone === "danger" ? theme.colors.dangerSoft : theme.colors.warningSoft;
  const onSyncPage = nav.current.name === "sync";

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityLabel={`${parts.join(", ")}. Ouvrir la synchronisation`}
      disabled={onSyncPage}
      onPress={() => nav.push({ name: "sync" })}
      style={{ backgroundColor: bg, paddingVertical: 6, paddingHorizontal: 12, flexDirection: "row", alignItems: "center", justifyContent: "center", gap: 6, borderBottomWidth: 1, borderBottomColor: theme.colors.border }}
    >
      <Icon name={isOnline ? (isSyncing ? "sync" : "cloud-upload-outline") : "cloud-offline-outline"} size={14} color={fg} />
      <Text style={{ color: fg, fontSize: 12, fontFamily: theme.font.family.semibold, flexShrink: 1 }} numberOfLines={2}>
        {parts.join(" · ")}
      </Text>
      {onSyncPage ? null : <Icon name="chevron-forward" size={14} color={fg} />}
    </Pressable>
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
