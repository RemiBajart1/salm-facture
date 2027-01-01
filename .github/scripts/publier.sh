#!/usr/bin/env bash
# Crée la release GitHub $1 sur le commit déployé ($2 : « --prerelease » pour le test).
set -euo pipefail

tag="$1"

if existant="$(gh api "repos/$GITHUB_REPOSITORY/commits/$tag" --jq .sha 2>/dev/null)"; then
  # Relance d'un job : la release est déjà là.
  [ "$existant" = "$GITHUB_SHA" ] && exit 0
  echo "::error::$tag désigne déjà un autre commit. Relancer un nouveau déploiement."
  exit 1
fi

printf '%s\n' "$NOTES" | gh release create "$tag" --target "$GITHUB_SHA" --title "$tag" --notes-file - ${2:-}
