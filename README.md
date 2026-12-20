# Vinkällaren

Enkel vinkällarapp i PHP + MySQL/MariaDB, tänkt att köras hos one.com.

## Köra lokalt

```bash
docker compose up -d                          # MariaDB på 127.0.0.1:3307, skapar tabellerna
cp web/app/config.example.php web/app/config.php   # lägg in anthropic_key för AI-funktionerna
(cd web/app && composer install)              # Anthropics PHP-SDK hamnar i web/app/vendor
php bin/import.php "csv/My Cellar.csv"        # CellarTracker-export
php bin/enrich.php                            # AI-profiler för viner som saknar en
php -S 127.0.0.1:8080 -t web                  # öppna http://127.0.0.1:8080
```

Importen kan köras om. Viner som redan finns får uppdaterade uppgifter, men deras flaskor rörs inte.

## Struktur

- `web/` – det som laddas upp till webbhotellet. `web/app/` är spärrad med `.htaccess`.
- `sql/schema.sql` – tabellerna (`wines`, och `bottles` med en rad per flaska).
- `bin/` – kommandoradsverktyg: import, AI-profiler och lösenordshash.

## AI

All AI-kod ligger i `web/app/ai.php` och använder Claude via Anthropics PHP-SDK.

- **Vinprofil** – stil, fyllighet/strävhet/syra/sötma, servering och matförslag. Skapas en gång per vin
  och sparas i `wine_ai`. `php bin/enrich.php` tar alla som saknas, knappen på vinsidan tar ett vin.
- **Middag** – beskriv maten och få två–tre flaskor ur källaren. Varje fråga är ett AI-anrop och sparas i `pairings`.

## Lösenord

Lokalt krävs ingen inloggning när `password_hash` är tomt. Utanför localhost vägrar appen starta utan lösenord.
Skapa en hash med `php bin/hash-password.php` och lägg den i `web/app/config.php`.
