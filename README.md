# Vinkällaren

Enkel vinkällarapp i PHP + MySQL/MariaDB, tänkt att köras hos one.com.

## Köra lokalt

```bash
docker compose up -d                          # MariaDB på 127.0.0.1:3307, skapar tabellerna
cp web/app/config.example.php web/app/config.php   # lägg in requesty_key för AI-funktionerna
php bin/import.php "csv/My Cellar.csv"        # CellarTracker-export
php bin/enrich.php                            # AI-profiler för viner som saknar en
php -S 127.0.0.1:8080 -t web                  # öppna http://127.0.0.1:8080
```

Importen kan köras om. Viner som redan finns får uppdaterade uppgifter, men deras flaskor rörs inte.

## Struktur

- `web/` – det som laddas upp till webbhotellet. `web/app/` är spärrad med `.htaccess`.
- `sql/schema.sql` – tabellerna, alla med prefixet `vin_` (`vin_wines`, och `vin_bottles` med en rad per flaska).
- `bin/` – kommandoradsverktyg: import, AI-profiler, modellista, lösenordshash, bygge och uppladdning.

## AI

All AI-kod ligger i `web/app/ai.php` och anropar [Requesty](https://requesty.ai), en gateway med
OpenAI-kompatibelt API, med vanlig curl. Inga externa PHP-bibliotek behövs.

Inställningarna står i `config.php`:

- `requesty_key` – API-nyckeln. Tom nyckel stänger av AI-funktionerna.
- `ai_model` – modellen, skriven som hos Requesty, t.ex. `anthropic/claude-opus-5-5` eller
  `openai/gpt-4o-mini`. `php bin/models.php` listar modeller med pris, `php bin/models.php claude` filtrerar.
- `ai_effort` (valfritt) – hur mycket modellen ska resonera: `low`, `medium` eller `high`.
- `ai_base_url` (valfritt) – `https://router.eu.requesty.ai/v1` för behandling inom EU.

Appen ber om svar enligt ett JSON-schema. Om modellen inte stöder det görs ett nytt försök med vanligt
JSON-läge. Byte av modell påverkar bara nya anrop; sparade profiler görs om med `php bin/enrich.php --all`.

- **Vinprofil** – stil, fyllighet/strävhet/syra/sötma, servering och matförslag. Skapas en gång per vin
  och sparas i `vin_wine_ai`. `php bin/enrich.php` tar alla som saknas, knappen på vinsidan tar ett vin.
- **Etikettskanning** – på Lägg till: fota etiketten så fylls formuläret i (namn, årgång, typ, druva, ursprung,
  uppskattat drickfönster och pris). Bilden krymps i webbläsaren, skickas till modellen och sparas inte.
  Modellen måste kunna läsa bilder (kolumnen `bild` i `php bin/models.php`). Nya viner får en profil direkt när de sparas.
- **Middag** – beskriv maten och få två–tre flaskor ur källaren. Varje fråga är ett AI-anrop och sparas i `vin_pairings`.
- **Köp** – förslag på vad som är värt att köpa på Systembolaget, antingen att lagra 1–10 år (utgår från luckorna i källaren) eller till en planerad middag. AI:n ser inte Systembolagets aktuella sortiment, så varje förslag har en sökknapp dit. Sparas i `vin_buy`.
- **Platser** (länk i sidfoten) – lägg upp ställ, hyllor och lådor en gång och välj sedan plats i en lista för varje flaska. Hela vinet eller alla flaskor utan plats kan flyttas på en gång.

Tabellerna `vin_places` och `vin_buy` skapas automatiskt första gången man loggar in efter en uppdatering.

## Lägga upp hos one.com

Appen fungerar i webbroten eller i en undermapp, t.ex. `https://www.exempel.se/vin/`.

1. **Databas.** Skapa en databas i one.coms kontrollpanel (PHP- och databasinställningar) och välj PHP 8.1 eller nyare.
2. **Appens inställningar.** Kopiera `web/app/config.example.php` till `web/app/config.prod.php` och fyll i
   databasens värd, namn, användare och lösenord, `requesty_key`, `ai_model` och en `password_hash`
   (skapas med `php bin/hash-password.php`).
3. **SFTP-uppgifter.** Kopiera `deploy.conf.example` till `deploy.conf` och fyll i uppgifterna från
   kontrollpanelen (SSH & SFTP Administration).
4. **Data.** Kör `bin/build.sh` och importera `dist/database.sql` i phpMyAdmin. Filen innehåller viner,
   flaskor, historik och AI-profiler från den lokala databasen. Gör det bara första gången: importen
   ersätter appens tabeller (de som börjar på `vin_`). Andra tabeller i databasen rörs inte.
5. **Filer.** Kör `bin/deploy.sh`. Samma kommando används för senare uppdateringar.

`config.prod.php`, `deploy.conf` och `dist/` checkas aldrig in.

## Lösenord

Lokalt krävs ingen inloggning när `password_hash` är tomt. Utanför localhost vägrar appen starta utan lösenord.
Skapa en hash med `php bin/hash-password.php` och lägg den i `web/app/config.php`.
