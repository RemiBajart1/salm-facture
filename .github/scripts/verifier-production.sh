#!/usr/bin/env bash
# Refuse de remplacer la production par un déploiement dépassé (validation tardive).
set -euo pipefail

version="$1"

for tag in $(git tag --list 'v*' | grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' || true); do
  commit="$(git rev-list -n 1 "$tag")"
  git merge-base --is-ancestor "$commit" "$GITHUB_SHA" \
    || { echo "::error::$tag, plus récent, est déjà en production. Relancer un nouveau déploiement."; exit 1; }
  [ "$tag" != "v$version" ] || [ "$commit" = "$GITHUB_SHA" ] \
    || { echo "::error::v$version est déjà en production avec un autre contenu. Relancer un nouveau déploiement."; exit 1; }
done
