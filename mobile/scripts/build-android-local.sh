#!/usr/bin/env bash
# APK Android compilé en local, sans EAS : ./scripts/build-android-local.sh [preview|development|production]
#
#   preview (défaut) : APK release (signé avec la clé de débogage), API de production
#   development      : APK debug, API http://10.0.2.2:8082 (le site local vu depuis l'émulateur)
#   production       : APK release, identifiant de production (pour un test avant le store)
#
# Utilise Java et le SDK de l'hôte s'ils sont là (JAVA_HOME, ANDROID_HOME), sinon l'image
# Docker de Dockerfile.android avec le SDK de l'hôte monté. Les sources sont copiées dans un
# dossier de travail : le dépôt n'est pas modifié. APK produit dans mobile/dist-android/.
set -euo pipefail

VARIANT="${1:-preview}"
case "$VARIANT" in
  development) TASK=assembleDebug; OUT=debug; API_URL="${EXPO_PUBLIC_API_URL:-http://10.0.2.2:8082}"; APP_VARIANT=development ;;
  preview) TASK=assembleRelease; OUT=release; API_URL="${EXPO_PUBLIC_API_URL:-https://scores.leofranz.fr}"; APP_VARIANT=preview ;;
  production) TASK=assembleRelease; OUT=release; API_URL="${EXPO_PUBLIC_API_URL:-https://scores.leofranz.fr}"; APP_VARIANT= ;;
  *) echo "Variante inconnue : $VARIANT (preview, development ou production)" >&2; exit 2 ;;
esac

MOBILE_DIR="$(cd "$(dirname "$0")/.." && pwd)"
REPO_DIR="$(cd "$MOBILE_DIR/.." && pwd)"
ANDROID_HOME="${ANDROID_HOME:-$HOME/Android/Sdk}"
WORK="${SCORES_ANDROID_WORK:-$HOME/.cache/scores-android-build}"
DIST="$MOBILE_DIR/dist-android"

if [ ! -d "$ANDROID_HOME/platform-tools" ]; then
  echo "SDK Android introuvable (ANDROID_HOME=$ANDROID_HOME)." >&2
  exit 1
fi

mkdir -p "$WORK/src" "$WORK/cache" "$DIST"
# Copie propre des sources (sans node_modules ni dossiers natifs générés).
rsync -a --delete --exclude node_modules --exclude android --exclude ios --exclude .expo --exclude dist-android \
  "$MOBILE_DIR/" "$WORK/src/"

BUILD_CMD="set -e
cd /work/src 2>/dev/null || cd \"$WORK/src\"
npm ci --no-audit --no-fund
export EXPO_PUBLIC_API_URL='$API_URL' APP_VARIANT='$APP_VARIANT' CI=1 NODE_ENV=production
npx expo prebuild --platform android --clean --no-install
cd android
./gradlew --no-daemon $TASK"

if command -v java >/dev/null 2>&1; then
  ANDROID_HOME="$ANDROID_HOME" ANDROID_SDK_ROOT="$ANDROID_HOME" bash -c "$BUILD_CMD"
else
  docker build -q -t scores-android-builder -f "$REPO_DIR/Dockerfile.android" "$REPO_DIR" >/dev/null
  docker run --rm \
    -v "$WORK/src:/work/src" -v "$WORK/cache:/cache" -v "$ANDROID_HOME:/opt/android-sdk" \
    scores-android-builder bash -c "$BUILD_CMD"
fi

APK=$(find "$WORK/src/android/app/build/outputs/apk/$OUT" -name '*.apk' | head -1)
TARGET="$DIST/scores-$VARIANT.apk"
cp "$APK" "$TARGET"
echo "APK : $TARGET ($(du -h "$TARGET" | cut -f1))"
