import { Ionicons } from "@expo/vector-icons";
import type { ComponentProps } from "react";
import { useAppTheme } from "../../context/ThemeContext";

export type IconName = ComponentProps<typeof Ionicons>["name"];

type Props = {
  name: IconName;
  size?: number;
  color?: string;
};

// Icône vectorielle (famille unique : Ionicons). Décorative : masquée des lecteurs d'écran,
// le libellé est porté par le bouton ou le texte voisin.
export function Icon({ name, size = 20, color }: Props) {
  const { theme } = useAppTheme();
  return (
    <Ionicons
      name={name}
      size={size}
      color={color ?? theme.colors.text}
      accessibilityElementsHidden
      importantForAccessibility="no-hide-descendants"
    />
  );
}
