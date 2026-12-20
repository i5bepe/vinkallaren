#!/usr/bin/env bash
# Bygger appen och laddar upp den till one.com över SFTP.
#   bin/deploy.sh          bara appens egna filer (snabbt, det vanliga)
#   bin/deploy.sh --all    allt inklusive vendor-biblioteken (första gången,
#                          och när composer-paketen har ändrats)
# Databasen laddas inte upp härifrån, se README.
set -euo pipefail
cd "$(dirname "$0")/.."

conf=${DEPLOY_CONF:-deploy.conf}
if [[ ! -f $conf ]]; then
  echo "Saknar deploy.conf. Kopiera deploy.conf.example dit och fyll i SFTP-uppgifterna." >&2
  exit 1
fi
# shellcheck disable=SC1091
source "$conf"
: "${SFTP_HOST:?SFTP_HOST saknas i deploy.conf}" "${SFTP_USER:?SFTP_USER saknas i deploy.conf}" "${SFTP_PATH:?SFTP_PATH saknas i deploy.conf}"

bin/build.sh --no-db

batch=$(mktemp)
askpass=$(mktemp)
trap 'rm -f "$batch" "$askpass"' EXIT

{
  echo "-mkdir $SFTP_PATH"
  echo "cd $SFTP_PATH"
  echo "lcd dist/vinkallaren"
  if [[ ${1:-} == --all ]]; then
    echo "put -r ."
  else
    echo "put index.php"
    echo "put .htaccess"
    echo "put manifest.webmanifest"
    echo "-mkdir assets"
    echo "put -r assets"
    echo "-mkdir app"
    echo "put app/.htaccess app/"
    echo "put app/*.php app/"
    echo "put app/composer.* app/"
    echo "-mkdir app/pages"
    echo "put -r app/pages app/"
  fi
} > "$batch"

opts=(-P "${SFTP_PORT:-22}" -o StrictHostKeyChecking=accept-new)
if [[ -n ${SFTP_PASS:-} ]]; then
  # Lösenordet lämnas till sftp via ett hjälpskript, aldrig på kommandoraden.
  printf '#!/bin/sh\nprintf "%%s\\n" "$SFTP_PASS"\n' > "$askpass"
  chmod 700 "$askpass"
  export SFTP_PASS SSH_ASKPASS="$askpass" SSH_ASKPASS_REQUIRE=force
  # BatchMode=no måste stå före -b, annars stänger -b av lösenordsinloggning.
  opts+=(-o BatchMode=no -o PreferredAuthentications=password,keyboard-interactive -o PubkeyAuthentication=no)
fi
opts+=(-b "$batch")

echo "Laddar upp till $SFTP_USER@$SFTP_HOST:$SFTP_PATH ..."
# "mkdir ... Failure" betyder bara att mappen redan finns.
sftp "${opts[@]}" "$SFTP_USER@$SFTP_HOST" 2> >(grep -v '^remote mkdir' >&2) > /dev/null
echo "Klart."
