#!/usr/bin/env bash
# Audit en lecture seule du dossier d'uploads : signale tout fichier qui n'est pas une image
# légitime (scripts, extensions inattendues, code PHP caché dans une image).
# Ne modifie ni ne supprime rien.
#
# Usage : bin/audit-uploads.sh [dossier]   (défaut : data/uploads)
set -u
DIR="${1:-data/uploads}"
if [ ! -d "$DIR" ]; then
    echo "Dossier introuvable : $DIR" >&2
    exit 2
fi

suspects=0
echo "Audit de $DIR ($(find "$DIR" -type f | wc -l) fichiers)"
echo

while IFS= read -r -d '' f; do
    name=$(basename "$f")
    [ "$name" = ".gitkeep" ] && continue
    reasons=()

    case "${name,,}" in
        *.jpg|*.jpeg|*.png|*.gif|*.webp) ;;
        *) reasons+=("extension inattendue") ;;
    esac

    mime=$(file -b --mime-type "$f" 2>/dev/null || echo inconnu)
    case "$mime" in
        image/jpeg|image/png|image/gif|image/webp) ;;
        *) reasons+=("contenu $mime") ;;
    esac

    if grep -aqiE '<\?php|<\?=|eval\(|base64_decode|system\(|shell_exec|passthru' "$f"; then
        reasons+=("code PHP/commande détecté")
    fi

    if [ ${#reasons[@]} -gt 0 ]; then
        suspects=$((suspects + 1))
        printf 'SUSPECT  %s\n         %s | %s octets | modifié %s\n         %s\n' \
            "$f" "$mime" "$(stat -c %s "$f")" "$(stat -c %y "$f" | cut -d. -f1)" "$(IFS=', '; echo "${reasons[*]}")"
    fi
done < <(find "$DIR" -type f -print0)

echo
if [ "$suspects" -eq 0 ]; then
    echo "Aucun fichier suspect."
else
    echo "$suspects fichier(s) suspect(s). Ne pas les ouvrir via le navigateur ;"
    echo "les mettre de côté (hors du dossier web) et vérifier les logs Apache pour leurs URL."
    exit 1
fi
