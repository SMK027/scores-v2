// Variantes de build (eas.json › APP_VARIANT) : les builds de développement et de préversion
// s'installent à côté de la version de production (identifiant et nom distincts).
const VARIANTS = {
  development: { suffix: ".dev", name: "Scores (dev)" },
  preview: { suffix: ".preview", name: "Scores (préversion)" },
};

module.exports = ({ config }) => {
  const existingExtra = config.extra || {};
  const existingEas = existingExtra.eas || {};
  const variant = VARIANTS[process.env.APP_VARIANT];

  return {
    ...config,
    name: variant ? variant.name : config.name,
    ios: {
      ...config.ios,
      bundleIdentifier: (config.ios?.bundleIdentifier || "com.smk.scoresmobile") + (variant ? variant.suffix : ""),
    },
    android: {
      ...config.android,
      package: (config.android?.package || "com.smk.scoresmobile") + (variant ? variant.suffix : ""),
    },
    plugins: [...new Set([...(config.plugins || []), "expo-font", "expo-notifications", "expo-sqlite"])],
    extra: {
      ...existingExtra,
      eas: {
        ...existingEas,
        projectId: process.env.EXPO_PROJECT_ID || existingEas.projectId,
      },
    },
  };
};
