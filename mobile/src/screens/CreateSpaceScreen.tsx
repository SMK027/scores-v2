import { useRef, useState } from "react";
import { Button, Card, InlineAlert, Screen, ScreenHeader, TextField } from "../components/ui";
import type { TextInput } from "../components/ui";
import { ApiError, createSpace } from "../services/api";
import type { Space } from "../types/api";
import { FormTips } from "./FormTips";

type Props = {
  token: string;
  onBack: () => void;
  onCreated: (space: Space) => void;
};

const NAME_MAX = 100;
const DESC_MAX = 280;

const TIPS = [
  "Choisissez un nom court et mémorable.",
  "Un bon nom décrit l'activité ou le groupe.",
  "Exemples : Soirée belote, Tournoi ping-pong, Équipe A vs B…",
];

export function CreateSpaceScreen({ token, onBack, onCreated }: Props) {
  const [name, setName] = useState("");
  const [description, setDescription] = useState("");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [nameError, setNameError] = useState<string | null>(null);
  const descriptionRef = useRef<TextInput>(null);

  const submit = async () => {
    const trimmed = name.trim();
    if (trimmed.length < 2) {
      setNameError(trimmed ? "Le nom doit contenir au moins 2 caractères." : "Le nom de l'espace est requis.");
      return;
    }
    try {
      setSaving(true);
      setError(null);
      onCreated(await createSpace(token, { name: trimmed, description: description.trim() || undefined }));
    } catch (err) {
      setError(err instanceof ApiError ? err.message : "Impossible de créer l'espace. Veuillez réessayer.");
    } finally {
      setSaving(false);
    }
  };

  return (
    <Screen
      keyboard
      header={<ScreenHeader title="Nouvel espace" subtitle="Vos parties, joueurs et compétitions au même endroit" onBack={onBack} />}
      footer={<Button label="Créer l'espace" icon="checkmark" loading={saving} disabled={name.trim().length < 2} onPress={() => void submit()} />}
    >
      {error ? <InlineAlert message={error} /> : null}
      <Card>
        <TextField
          label="Nom de l'espace"
          value={name}
          onChangeText={(value) => {
            setName(value);
            if (nameError) setNameError(null);
          }}
          placeholder="Ex : Soirée belote, Tournoi ping-pong…"
          maxLength={NAME_MAX}
          showCount
          error={nameError}
          returnKeyType="next"
          onSubmitEditing={() => descriptionRef.current?.focus()}
          autoFocus
        />
        <TextField
          ref={descriptionRef}
          label="Description (optionnelle)"
          value={description}
          onChangeText={setDescription}
          placeholder="Ex : Parties du vendredi soir entre collègues…"
          maxLength={DESC_MAX}
          showCount
          multiline
        />
      </Card>
      <FormTips tips={TIPS} />
    </Screen>
  );
}
