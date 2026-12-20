#!/usr/bin/env bash
# Bygger det som ska upp till one.com:
#   dist/vinkallaren.zip  - appen, packas upp i webbutrymmet
#   dist/database.sql     - hela den lokala databasen, importeras i phpMyAdmin
#
# Kräver web/app/config.prod.php (kopia av config.example.php med one.com-uppgifterna).
#   bin/build.sh            bygg båda
#   bin/build.sh --no-db    bara zip-filen (när databasen redan finns hos one.com)
set -euo pipefail
cd "$(dirname "$0")/.."

prod=${PROD_CONFIG:-web/app/config.prod.php}
if [[ ! -f $prod ]]; then
  echo "Saknar $prod. Kopiera web/app/config.example.php dit och fyll i one.com-uppgifterna." >&2
  exit 1
fi
php -r '
  $c = require $argv[1];
  $bad = [];
  if (($c["password_hash"] ?? "") === "") $bad[] = "password_hash är tomt (kör php bin/hash-password.php)";
  if (str_contains($c["db_dsn"] ?? "", "127.0.0.1")) $bad[] = "db_dsn pekar på den lokala databasen";
  if (($c["anthropic_key"] ?? "") === "") fwrite(STDERR, "Obs: anthropic_key är tomt, AI-funktionerna blir avstängda.\n");
  if ($bad) { fwrite(STDERR, "config.prod.php: " . implode("; ", $bad) . "\n"); exit(1); }
' "$prod"

if [[ ! -f web/app/vendor/autoload.php ]]; then
  echo "Saknar web/app/vendor. Kör: (cd web/app && composer install --no-dev)" >&2
  exit 1
fi

rm -rf dist/vinkallaren dist/vinkallaren.zip
mkdir -p dist/vinkallaren
rsync -a --exclude 'app/config.php' --exclude 'app/config.prod.php' --exclude '*:Zone.Identifier' \
  --exclude 'vendor/*/*/tests' --exclude 'vendor/*/*/examples' --exclude 'vendor/*/*/.github' \
  web/ dist/vinkallaren/
cp "$prod" dist/vinkallaren/app/config.php
(cd dist && zip -qr vinkallaren.zip vinkallaren)
echo "dist/vinkallaren.zip  $(du -h dist/vinkallaren.zip | cut -f1), $(find dist/vinkallaren -type f | wc -l) filer"

if [[ ${1:-} != --no-db ]]; then
  # vin_login_fails och sandbox-raden från nyare mariadb-dump ska inte med.
  docker compose exec -T db mariadb-dump -uvin -pvin --no-tablespaces --skip-comments \
    --ignore-table=vinkallare.vin_login_fails vinkallare | grep -v '^/\*M!999999' > dist/database.sql
  sed -n '/TABLE IF NOT EXISTS vin_login_fails/,/^) ENGINE/p' sql/schema.sql | sed '1i\\' >> dist/database.sql
  echo "dist/database.sql     $(du -h dist/database.sql | cut -f1)"
fi
