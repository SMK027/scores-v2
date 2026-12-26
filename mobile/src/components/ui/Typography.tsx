import { forwardRef } from "react";
import { Text as RNText, TextInput as RNTextInput, StyleSheet } from "react-native";
import type { TextInputProps, TextProps } from "react-native";
import { fontFamilies } from "../../styles";

// Text / TextInput avec la police Inter par défaut. Un style qui précise
// fontFamily (theme.font.family.semibold…) prend le pas sur ce défaut.
const base = StyleSheet.create({
  text: { fontFamily: fontFamilies.regular },
});

export const Text = forwardRef<RNText, TextProps>(function Text({ style, ...props }, ref) {
  return <RNText ref={ref} {...props} style={[base.text, style]} />;
});

export const TextInput = forwardRef<RNTextInput, TextInputProps>(function TextInput({ style, ...props }, ref) {
  return <RNTextInput ref={ref} {...props} style={[base.text, style]} />;
});

// Types d'instance, pour useRef<TextInput>(…) comme avec react-native.
export type Text = RNText;
export type TextInput = RNTextInput;
