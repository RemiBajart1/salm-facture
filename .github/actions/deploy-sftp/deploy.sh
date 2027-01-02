#!/usr/bin/env bash
# Synchronise le dossier $1 vers $SFTP_REMOTE_DIR par SFTP (sans shell distant).
set -euo pipefail

source_dir="$1"

for nom in SFTP_HOST SFTP_USER SFTP_REMOTE_DIR SFTP_KNOWN_HOSTS; do
  [ -n "${!nom:-}" ] && [ "${!nom}" != A_RENSEIGNER ] \
    || { echo "::error::Variable $nom à renseigner dans l'environnement GitHub."; exit 1; }
done
[ -n "${SFTP_PRIVATE_KEY:-}${LFTP_PASSWORD:-}" ] \
  || { echo "::error::Définir le secret SFTP_PASSWORD ou SFTP_PRIVATE_KEY."; exit 1; }

# Le dossier distant est remplacé en entier : uniquement celui du plugin.
remote_dir="${SFTP_REMOTE_DIR%/}"
case "$remote_dir" in
  wp-content/plugins/locagest|*/wp-content/plugins/locagest) ;;
  *) echo "::error::SFTP_REMOTE_DIR doit se terminer par wp-content/plugins/locagest."; exit 1 ;;
esac

[ -f "$source_dir/locagest.php" ] && [ -f "$source_dir/vendor/autoload.php" ] \
  || { echo "::error::Paquet incomplet."; exit 1; }

secrets_dir="$(mktemp -d)"
trap 'rm -rf "$secrets_dir"' EXIT
printf '%s\n' "$SFTP_KNOWN_HOSTS" > "$secrets_dir/known_hosts"

# Envoi à côté puis échange : WordPress ne doit jamais charger un plugin à moitié copié.
# Dossiers temporaires dans wp-content, hors de plugins/ pour ne pas y être détectés.
wp_content="${remote_dir%plugins/locagest}"
new_dir="${wp_content}locagest-nouveau"
old_dir="${wp_content}locagest-ancien"

ssh_cmd="ssh -a -x -o StrictHostKeyChecking=yes -o UserKnownHostsFile=$secrets_dir/known_hosts"
if [ -n "${SFTP_PRIVATE_KEY:-}" ]; then
  (umask 077; printf '%s\n' "$SFTP_PRIVATE_KEY" | tr -d '\r' > "$secrets_dir/key")
  ssh_cmd="$ssh_cmd -o BatchMode=yes -o IdentitiesOnly=yes -i $secrets_dir/key"
  login="-u \"$SFTP_USER\","
else
  # Le mot de passe passe par LFTP_PASSWORD, jamais par la ligne de commande.
  export LFTP_PASSWORD
  login="--env-password -u \"$SFTP_USER\""
fi

# $1 : commandes lftp à exécuter une fois connecté.
sftp_session() {
  lftp <<LFTP
set cmd:fail-exit true
set net:max-retries 3
set net:reconnect-interval-base 5
set net:reconnect-interval-multiplier 1
set net:timeout 20
set sftp:connect-program "$ssh_cmd"
open $login sftp://$SFTP_HOST:${SFTP_PORT:-22}
$1
LFTP
}

if ! sftp_session "set cmd:fail-exit false
rm -r -f \"$new_dir\" \"$old_dir\"
set cmd:fail-exit true
mkdir -p -f \"$remote_dir\"
mirror --reverse --delete --transfer-all --no-perms --parallel=4 --verbose \"$source_dir\" \"$new_dir\"
mv \"$remote_dir\" \"$old_dir\"
mv \"$new_dir\" \"$remote_dir\"
set cmd:fail-exit false
rm -r -f \"$old_dir\""; then
  # Échec entre les deux renommages : l'ancienne version reprend sa place.
  # Sans effet si le plugin est resté en place (l'ancien dossier n'existe pas).
  sftp_session "mv \"$old_dir\" \"$remote_dir\"" || true
  echo "::error::Déploiement interrompu. Vérifier que l'extension LocaGest est toujours présente."
  exit 1
fi
