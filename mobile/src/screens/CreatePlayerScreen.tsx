import { useMemo, useState } from "react";
import { AutocompleteSelect } from "../components/AutocompleteSelect";
import { Button, Card, InlineAlert, Screen, ScreenHeader, TextField } from "../components/ui";
import { ApiError, createPlayer } from "../services/api";
import type { Space } from "../types/api";
import { FormTips } from "./FormTips";
import { useSpaceData } from "./space/useSpaceData";

type Props = {
  token: string;
  space: Space;
  onBack: () => void;
  onCreated: () => void;
};

const NAME_MAX = 100;

const TIPS = [
  "Le nom peut être un pseudo, un prénom ou un surnom.",
  "Liez le joueur à un compte membre pour qu'il suive ses propres stats.",
  "Un espace peut accueillir autant de joueurs que nécessaire.",
];

export function CreatePlayerScreen({ token, space, onBack, onCreated }: Props) {
  const data = useSpaceData(token, space.id);
  const [name, setName] = useState("");
  const [memberQuery, setMemberQuery] = useState("");
  const [userId, setUserId] = useState<number | null>(null);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [nameError, setNameError] = useState<string | null>(null);

  // Comptes membres pas encore rattachés à un joueur.
  const memberOptions = useMemo(() => {
    const linked = new Set(data.players.map((p) => p.user_id).filter((id): id is number => id != null));
    return data.members.filter((m) => !linked.has(m.user_id)).map((m) => ({ id: m.user_id, label: m.username }));
  }, [data.members, data.players]);

  const submit = async () => {
    const trimmed = name.trim();
    if (trimmed.length < 2) {
      setNameError(trimmed ? "Le nom doit contenir au moins 2 caractères." : "Le nom du joueur est requis.");
      return;
    }
    try {
      setSaving(true);
      setError(null);
      await createPlayer(token, space.id, { name: trimmed, userId });
      void data.reload();
      onCreated();
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de créer le joueur. Veuillez réessayer.");
    } finally {
      setSaving(false);
    }
  };

  return (
    <Screen
      keyboard
      loading={!data.loaded}
      header={<ScreenHeader eyebrow={space.name} title="Nouveau joueur" onBack={onBack} />}
      footer={<Button label="Ajouter le joueur" icon="person-add-outline" loading={saving} disabled={name.trim().length < 2} onPress={() => void submit()} />}
    >
      {error ? <InlineAlert message={error} /> : null}
      <Card>
        <TextField
          label="Nom du joueur"
          value={name}
          onChangeText={(value) => {
            setName(value);
            if (nameError) setNameError(null);
          }}
          placeholder="Ex : Alice, Bob, Équipe rouge…"
          maxLength={NAME_MAX}
          showCount
          error={nameError}
          autoFocus
        />
        <AutocompleteSelect
          label="Compte membre (optionnel)"
          query={memberQuery}
          onQueryChange={setMemberQuery}
          options={memberOptions}
          onSelect={(id) => {
            setUserId(id);
            setMemberQuery(data.members.find((m) => m.user_id === id)?.username ?? "");
          }}
          placeholder="Rechercher un membre…"
        />
        {userId ? (
          <Button
            label="Retirer la liaison"
            variant="dangerGhost"
            size="sm"
            icon="unlink-outline"
            onPress={() => {
              setUserId(null);
              setMemberQuery("");
            }}
          />
        ) : null}
      </Card>
      <FormTips tips={TIPS} />
    </Screen>
  );
}
