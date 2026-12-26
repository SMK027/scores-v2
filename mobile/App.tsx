import { StatusBar } from "expo-status-bar";
import { SafeAreaProvider } from "react-native-safe-area-context";
import {
  useFonts,
  Inter_400Regular,
  Inter_500Medium,
  Inter_600SemiBold,
  Inter_700Bold,
} from "@expo-google-fonts/inter";
import { MobileApp } from "./src/MobileApp";

export default function App() {
  // Polices Inter (src/styles/theme.ts → fontFamilies). Rien n'est affiché avant leur
  // chargement pour éviter un saut de police ; en cas d'échec, la police système prend le relais.
  const [fontsLoaded, fontError] = useFonts({
    Inter_400Regular,
    Inter_500Medium,
    Inter_600SemiBold,
    Inter_700Bold,
  });

  if (!fontsLoaded && !fontError) {
    return null;
  }

  return (
    <SafeAreaProvider>
      <StatusBar hidden />
      <MobileApp />
    </SafeAreaProvider>
  );
}
