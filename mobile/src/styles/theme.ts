export type ThemePreference = "system" | "light" | "dark";
export type ResolvedTheme = "light" | "dark";

// Jetons de design de l'application mobile, alignés sur le site (resources/css/base/variables.css) :
// style sobre, accent indigo unique, neutres, police Inter. Les écrans n'utilisent que ces jetons.
export type AppTheme = {
  colors: {
    background: string;
    backgroundSoft: string;
    card: string;
    surfaceRaised: string;
    text: string;
    mutedText: string;
    primary: string;
    primarySoft: string;
    primaryStrong: string;
    onPrimary: string;
    brand: string;
    brandSoft: string;
    danger: string;
    dangerSoft: string;
    onDanger: string;
    border: string;
    borderStrong: string;
    success: string;
    successSoft: string;
    warning: string;
    warningSoft: string;
    info: string;
    infoSoft: string;
    overlay: string;
    pressed: string;
    gold: string;
    silver: string;
    bronze: string;
    /** Carte de membre : surface sombre fixe dans les deux thèmes. */
    memberCard: string;
    onMemberCard: string;
    onMemberCardMuted: string;
    memberCardLine: string;
    memberCardTint: string;
  };
  radius: {
    sm: number;
    md: number;
    lg: number;
    xl: number;
    pill: number;
  };
  spacing: {
    xs: number;
    sm: number;
    md: number;
    lg: number;
    xl: number;
    xxl: number;
  };
  /** Hauteur minimale des zones tactiles (44 pt iOS / 48 dp Android). */
  touch: {
    min: number;
    comfortable: number;
  };
  font: {
    family: {
      regular: string;
      medium: string;
      semibold: string;
      bold: string;
      extrabold: string;
      heavy: string;
      mono: string;
    };
    size: {
      xs: number;
      sm: number;
      md: number;
      lg: number;
      xl: number;
      xxl: number;
      xxxl: number;
    };
    weight: {
      regular: "400";
      medium: "500";
      semibold: "600";
      bold: "700";
      extrabold: "800";
      heavy: "900";
    };
    lineHeight: {
      tight: number;
      normal: number;
      relaxed: number;
    };
  };
  shadow: {
    sm: ShadowToken;
    card: ShadowToken;
    strong: ShadowToken;
  };
};

type ShadowToken = {
  shadowColor: string;
  shadowOpacity: number;
  shadowRadius: number;
  shadowOffset: { width: number; height: number };
  elevation: number;
};

/** Familles Inter chargées dans App.tsx (@expo-google-fonts/inter). */
export const fontFamilies = {
  regular: "Inter_400Regular",
  medium: "Inter_500Medium",
  semibold: "Inter_600SemiBold",
  bold: "Inter_700Bold",
  // Style sobre : les graisses extrêmes sont ramenées à 700.
  extrabold: "Inter_700Bold",
  heavy: "Inter_700Bold",
  mono: "monospace",
};

const shared = {
  // Rayons un peu plus généreux depuis la refonte mobile : cartes à 14, feuilles à 20.
  radius: {
    sm: 8,
    md: 10,
    lg: 14,
    xl: 20,
    pill: 999,
  },
  // Rythme 4/8 dp
  spacing: {
    xs: 4,
    sm: 8,
    md: 12,
    lg: 16,
    xl: 24,
    xxl: 32,
  },
  touch: {
    min: 44,
    comfortable: 48,
  },
  font: {
    family: fontFamilies,
    size: {
      xs: 12,
      sm: 13,
      md: 15,
      lg: 17,
      xl: 20,
      xxl: 24,
      xxxl: 28,
    },
    weight: {
      regular: "400" as const,
      medium: "500" as const,
      semibold: "600" as const,
      bold: "700" as const,
      extrabold: "800" as const,
      heavy: "900" as const,
    },
    lineHeight: {
      tight: 20,
      normal: 22,
      relaxed: 26,
    },
  },
};

export const lightTheme: AppTheme = {
  colors: {
    background: "#f6f7f9",
    backgroundSoft: "#f1f3f6",
    card: "#ffffff",
    surfaceRaised: "#ffffff",
    text: "#111827",
    mutedText: "#6b7280",
    primary: "#4f46e5",
    primarySoft: "#eef2ff",
    primaryStrong: "#4338ca",
    onPrimary: "#ffffff",
    brand: "#4f46e5",
    brandSoft: "#eef2ff",
    danger: "#b91c1c",
    dangerSoft: "#fef2f2",
    onDanger: "#ffffff",
    border: "#e5e7eb",
    borderStrong: "#d1d5db",
    success: "#047857",
    successSoft: "#ecfdf5",
    warning: "#92400e",
    warningSoft: "#fffbeb",
    info: "#0369a1",
    infoSoft: "#f0f9ff",
    overlay: "rgba(10, 12, 18, 0.45)",
    pressed: "rgba(17, 24, 39, 0.06)",
    gold: "#b45309",
    silver: "#64748b",
    bronze: "#9a3412",
    memberCard: "#1e1b4b",
    onMemberCard: "#ffffff",
    onMemberCardMuted: "rgba(255,255,255,0.7)",
    memberCardLine: "rgba(255,255,255,0.15)",
    memberCardTint: "rgba(255,255,255,0.06)",
  },
  ...shared,
  shadow: {
    sm: {
      shadowColor: "#101828",
      shadowOpacity: 0.05,
      shadowRadius: 2,
      shadowOffset: { width: 0, height: 1 },
      elevation: 1,
    },
    card: {
      shadowColor: "#101828",
      shadowOpacity: 0.06,
      shadowRadius: 3,
      shadowOffset: { width: 0, height: 1 },
      elevation: 1,
    },
    strong: {
      shadowColor: "#101828",
      shadowOpacity: 0.16,
      shadowRadius: 24,
      shadowOffset: { width: 0, height: 12 },
      elevation: 8,
    },
  },
};

export const darkTheme: AppTheme = {
  colors: {
    background: "#0b0d12",
    backgroundSoft: "#12151c",
    card: "#12151c",
    surfaceRaised: "#1a1e28",
    text: "#e6e8ee",
    mutedText: "#9aa3b2",
    primary: "#818cf8",
    primarySoft: "rgba(129, 140, 248, 0.14)",
    primaryStrong: "#a5b4fc",
    onPrimary: "#0b0d12",
    brand: "#818cf8",
    brandSoft: "rgba(129, 140, 248, 0.14)",
    danger: "#f87171",
    dangerSoft: "rgba(239, 68, 68, 0.12)",
    onDanger: "#0b0d12",
    border: "#262b36",
    borderStrong: "#353b48",
    success: "#34d399",
    successSoft: "rgba(16, 185, 129, 0.12)",
    warning: "#fbbf24",
    warningSoft: "rgba(245, 184, 61, 0.12)",
    info: "#38bdf8",
    infoSoft: "rgba(14, 165, 233, 0.12)",
    overlay: "rgba(0, 0, 0, 0.6)",
    pressed: "rgba(255, 255, 255, 0.06)",
    gold: "#fbbf24",
    silver: "#cbd5e1",
    bronze: "#fb923c",
    memberCard: "#1e1b4b",
    onMemberCard: "#ffffff",
    onMemberCardMuted: "rgba(255,255,255,0.7)",
    memberCardLine: "rgba(255,255,255,0.15)",
    memberCardTint: "rgba(255,255,255,0.06)",
  },
  ...shared,
  shadow: {
    sm: {
      shadowColor: "#000000",
      shadowOpacity: 0.4,
      shadowRadius: 2,
      shadowOffset: { width: 0, height: 1 },
      elevation: 1,
    },
    card: {
      shadowColor: "#000000",
      shadowOpacity: 0.4,
      shadowRadius: 3,
      shadowOffset: { width: 0, height: 1 },
      elevation: 1,
    },
    strong: {
      shadowColor: "#000000",
      shadowOpacity: 0.7,
      shadowRadius: 32,
      shadowOffset: { width: 0, height: 12 },
      elevation: 10,
    },
  },
};

export function resolveTheme(preference: ThemePreference, systemScheme: "light" | "dark" | null): ResolvedTheme {
  if (preference === "light") {
    return "light";
  }
  if (preference === "dark") {
    return "dark";
  }
  return systemScheme === "dark" ? "dark" : "light";
}

export function getThemeByMode(mode: ResolvedTheme): AppTheme {
  return mode === "dark" ? darkTheme : lightTheme;
}
