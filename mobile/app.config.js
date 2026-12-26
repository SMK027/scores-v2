module.exports = ({ config }) => {
  const existingExtra = config.extra || {};
  const existingEas = existingExtra.eas || {};

  return {
    ...config,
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
