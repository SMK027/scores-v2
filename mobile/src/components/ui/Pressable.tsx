import { forwardRef } from "react";
import { Pressable as RNPressable, StyleSheet } from "react-native";
import type { HostInstance, PressableProps, PressableStateCallbackType, StyleProp, ViewStyle } from "react-native";

// Pressable avec retour visuel à l'appui (opacité, sans changer la taille ni la position).
// Un style fonction ({ pressed }) => … reste pris en charge.
const pressedStyle = StyleSheet.create({ pressed: { opacity: 0.72 } }).pressed;

export const Pressable = forwardRef<HostInstance, PressableProps>(function Pressable({ style, disabled, ...props }, ref) {
  const composed = (state: PressableStateCallbackType): StyleProp<ViewStyle> => {
    const own = typeof style === "function" ? style(state) : style;
    return state.pressed && !disabled ? [own, pressedStyle] : own;
  };
  return <RNPressable ref={ref} disabled={disabled} {...props} style={composed} />;
});
