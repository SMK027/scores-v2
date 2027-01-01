import { useCallback, useEffect, useState } from "react";
import { Avatar, Badge, Button, Card, EmptyState, IconButton, ListRow, Pressable, Screen, ScreenHeader, Section, StatGrid } from "../components/ui";
import { useNotifications } from "../context/NotificationContext";
import { useSiteStatus } from "../context/SiteStatusContext";
import { useNavigation, useRefocusEffect } from "../navigation/Navigator";
import { fetchProfileStats, fetchSpaces } from "../services/api";
import { getCachedSpaces } from "../services/db";
import type { Invitation, ProfileStats, Space, User } from "../types/api";
import { getAvatarUri } from "../utils/avatar";
import { getRoleLabel } from "../utils/roles";

type Props = {
  token: string;
  user: User;
};

function greeting(): string {
  const hour = new Date().getHours();
  return hour < 5 ? "Bonsoir" : hour < 12 ? "Bonjour" : hour < 18 ? "Bon après-midi" : "Bonsoir";
}

/** Onglet Accueil : résumé d'activité, choses à traiter, accès rapide aux espaces. */
export function HomeScreen({ token, user }: Props) {
  const nav = useNavigation();
  const { isFeatureEnabled } = useSiteStatus();
  const refereeEnabled = isFeatureEnabled("competitions");
  const canCreateSpace = isFeatureEnabled("space_creation");
  const { unreadCount } = useNotifications();

  const [stats, setStats] = useState<ProfileStats | null>(null);
  const [spaces, setSpaces] = useState<Space[]>([]);
  const [invitations, setInvitations] = useState<Invitation[]>([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    const [profileStats, spacesResponse] = await Promise.allSettled([fetchProfileStats(token), fetchSpaces(token)]);
    if (profileStats.status === "fulfilled") setStats(profileStats.value);
    if (spacesResponse.status === "fulfilled") {
      setSpaces(spacesResponse.value.spaces);
      setInvitations(spacesResponse.value.pending_invitations ?? []);
    } else {
      setSpaces(await getCachedSpaces());
    }
    setLoading(false);
  }, [token]);

  useEffect(() => {
    void load();
  }, [load]);

  useRefocusEffect(() => void load());

  const refresh = async () => {
    setRefreshing(true);
    await load();
    setRefreshing(false);
  };

  const activeGames = spaces.reduce((sum, space) => sum + (space.games_count ?? 0), 0);
  const topSpaces = [...spaces].sort((a, b) => (b.games_count ?? 0) - (a.games_count ?? 0)).slice(0, 3);
  const openSpace = (space: Space) => nav.openInTab("spaces", [{ name: "space", space }]);

  const todo = [
    invitations.length > 0
      ? {
          key: "invitations",
          icon: "mail-unread-outline" as const,
          tone: "warning" as const,
          title: `${invitations.length} invitation${invitations.length > 1 ? "s" : ""} en attente`,
          subtitle: invitations.map((i) => i.space_name).join(", "),
          onPress: () => nav.switchTab("spaces"),
        }
      : null,
    unreadCount > 0
      ? {
          key: "notifications",
          icon: "notifications-outline" as const,
          tone: "primary" as const,
          title: `${unreadCount} notification${unreadCount > 1 ? "s" : ""} non lue${unreadCount > 1 ? "s" : ""}`,
          subtitle: "Voir les dernières activités",
          onPress: () => nav.switchTab("notifications"),
        }
      : null,
    activeGames > 0
      ? {
          key: "games",
          icon: "game-controller-outline" as const,
          tone: "success" as const,
          title: `${activeGames} partie${activeGames > 1 ? "s" : ""} en cours`,
          subtitle: "Dans vos espaces",
          onPress: () => nav.switchTab("spaces"),
        }
      : null,
  ].filter((item): item is NonNullable<typeof item> => !!item);

  return (
    <Screen
      header={
        <ScreenHeader
          eyebrow={greeting()}
          title={user.username}
          actions={
            <>
              <IconButton icon="search-outline" label="Rechercher dans tous mes espaces" onPress={() => nav.push({ name: "global-search" })} />
              <Pressable onPress={() => nav.switchTab("profile")} accessibilityRole="button" accessibilityLabel="Mon profil" hitSlop={6}>
                <Avatar uri={getAvatarUri(user.avatar)} label={user.username || user.email} size={44} />
              </Pressable>
            </>
          }
        />
      }
      loading={loading}
      refreshing={refreshing}
      onRefresh={() => void refresh()}
    >
      <StatGrid
        items={[
          { label: "Manches jouées", value: stats?.total_rounds ?? 0 },
          { label: "Taux de victoire", value: stats ? `${Math.round(stats.win_rate)} %` : "–", accent: true },
          { label: "Espaces", value: stats?.total_spaces ?? spaces.length, onPress: () => nav.switchTab("spaces") },
        ]}
      />

      {todo.length > 0 ? (
        <Section title="À traiter">
          <Card flush>
            {todo.map((item, index) => (
              <ListRow
                key={item.key}
                icon={item.icon}
                iconTone={item.tone}
                title={item.title}
                subtitle={item.subtitle}
                onPress={item.onPress}
                last={index === todo.length - 1}
              />
            ))}
          </Card>
        </Section>
      ) : null}

      <Section title="Mes espaces" actionLabel={spaces.length > 0 ? "Tout voir" : undefined} onAction={() => nav.switchTab("spaces")}>
        {topSpaces.length === 0 ? (
          <Card>
            <EmptyState
              icon="grid-outline"
              title="Aucun espace"
              message="Rejoignez un espace grâce à une invitation ou créez le vôtre."
              actionLabel="Voir les espaces"
              onAction={() => nav.switchTab("spaces")}
            />
          </Card>
        ) : (
          <Card flush>
            {topSpaces.map((space, index) => (
              <ListRow
                key={space.id}
                leading={<Avatar label={space.name} size={36} square />}
                title={space.name}
                subtitle={space.user_role ? getRoleLabel(space.user_role) : null}
                trailing={(space.games_count ?? 0) > 0 ? <Badge label={`${space.games_count} en cours`} tone="success" dot /> : undefined}
                onPress={() => openSpace(space)}
                last={index === topSpaces.length - 1}
              />
            ))}
          </Card>
        )}
      </Section>

      {refereeEnabled ? (
        <Section title="Compétitions">
          <Card flush>
            <ListRow
              icon="flag-outline"
              iconTone="success"
              title="Mode arbitre"
              subtitle="Saisir les scores d'une session de compétition"
              onPress={() => nav.push({ name: "referee-login" })}
              last
            />
          </Card>
        </Section>
      ) : null}

      {spaces.length === 0 && !loading && canCreateSpace ? <Button label="Créer un espace" variant="secondary" icon="add" onPress={() => nav.openInTab("spaces", [{ name: "create-space" }])} /> : null}
    </Screen>
  );
}
