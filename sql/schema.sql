-- Vinkällaren: databasschema (MySQL / MariaDB)
-- Alla tabeller har prefixet vin_ eftersom databasen delas med andra program.
-- Kör en gång, t.ex. via phpMyAdmin hos one.com.

CREATE TABLE IF NOT EXISTS vin_wines (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ct_id           INT UNSIGNED NULL UNIQUE,          -- CellarTracker iWine, för omimport
  name            VARCHAR(255) NOT NULL,
  producer        VARCHAR(255) NULL,
  vintage         SMALLINT UNSIGNED NULL,            -- NULL = utan årgång (NV)
  type            VARCHAR(20) NOT NULL DEFAULT 'red',-- red, white, rose, sparkling, sparkling_rose, orange, sweet, fortified
  size            VARCHAR(20) NOT NULL DEFAULT '750ml',
  varietal        VARCHAR(120) NULL,
  designation     VARCHAR(160) NULL,
  vineyard        VARCHAR(160) NULL,
  country         VARCHAR(80) NULL,
  region          VARCHAR(120) NULL,
  subregion       VARCHAR(120) NULL,
  appellation     VARCHAR(160) NULL,
  begin_consume   SMALLINT UNSIGNED NULL,
  end_consume     SMALLINT UNSIGNED NULL,
  window_source   VARCHAR(60) NULL,
  est_value       DECIMAL(10,2) NULL,                -- uppskattat värde per flaska
  price_paid      DECIMAL(10,2) NULL,                -- vad jag betalade per flaska
  currency        CHAR(3) NOT NULL DEFAULT 'SEK',
  community_score DECIMAL(4,1) NULL,
  notes           TEXT NULL,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_swedish_ci;

-- En rad per fysisk flaska. I källaren = consumed_on IS NULL.
CREATE TABLE IF NOT EXISTS vin_bottles (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  wine_id     INT UNSIGNED NOT NULL,
  location    VARCHAR(100) NULL,                     -- fritext: ställ / hylla / låda
  added_on    DATE NOT NULL,
  consumed_on DATE NULL,
  rating      TINYINT UNSIGNED NULL,                 -- 1–5
  note        TEXT NULL,
  CONSTRAINT vin_fk_bottles_wine FOREIGN KEY (wine_id) REFERENCES vin_wines(id) ON DELETE CASCADE,
  INDEX idx_bottles_wine (wine_id, consumed_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_swedish_ci;

-- AI-genererad vinprofil (stil, struktur, servering, matförslag) som JSON.
CREATE TABLE IF NOT EXISTS vin_wine_ai (
  wine_id    INT UNSIGNED PRIMARY KEY,
  profile    TEXT NOT NULL,
  model      VARCHAR(60) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT vin_fk_wine_ai_wine FOREIGN KEY (wine_id) REFERENCES vin_wines(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_swedish_ci;

-- Frågor om vin till maten, med AI-svaret som JSON.
CREATE TABLE IF NOT EXISTS vin_pairings (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  dish       TEXT NOT NULL,
  result     TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_swedish_ci;

-- Misslyckade inloggningar, för att bromsa lösenordsgissning. client = SHA-256 av IP-adressen.
CREATE TABLE IF NOT EXISTS vin_login_fails (
  id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  client CHAR(64) NOT NULL,
  at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_login_fails (at, client)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_swedish_ci;

-- Platser i källaren (ställ, hylla, låda). vin_bottles.location håller platsens namn.
CREATE TABLE IF NOT EXISTS vin_places (
  id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_swedish_ci;

-- Sparade inköpsförslag (kind: store = till källaren, dinner = till en middag).
CREATE TABLE IF NOT EXISTS vin_buy (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kind       VARCHAR(10) NOT NULL,
  request    TEXT NOT NULL,
  result     TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_swedish_ci;
