<?php
declare(strict_types=1);

date_default_timezone_set('Europe/Stockholm');

// Visa aldrig felmeddelanden med sökvägar eller databasuppgifter för besökare.
if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    set_exception_handler(function (Throwable $e): void {
        error_log('Vinkällaren: ' . get_class($e) . ': ' . $e->getMessage() . ' i ' . $e->getFile() . ':' . $e->getLine());
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/html; charset=utf-8');
        }
        $what = $e instanceof PDOException ? 'Det gick inte att nå databasen.' : 'Något gick fel.';
        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>Fel</title><p style="font-family:sans-serif;padding:2rem">' . $what
            . ' Försök igen om en stund. <a href="?">Till källaren</a></p>';
    });
}
mb_internal_encoding('UTF-8');

const TYPES = [
    'red'            => 'Rött',
    'white'          => 'Vitt',
    'rose'           => 'Rosé',
    'sparkling'      => 'Mousserande',
    'sparkling_rose' => 'Mousserande rosé',
    'orange'         => 'Orange',
    'sweet'          => 'Sött',
    'fortified'      => 'Starkvin',
];

function config(): array
{
    static $c;
    if ($c === null) {
        $file = getenv('VIN_CONFIG') ?: __DIR__ . '/config.php'; // VIN_CONFIG: annan fil, för test
        if (!is_file($file)) {
            http_response_code(500);
            exit('Saknar web/app/config.php. Kopiera config.example.php och fyll i.');
        }
        $c = require $file;
    }
    return $c;
}

function db(): PDO
{
    static $pdo;
    if ($pdo === null) {
        $c = config();
        $pdo = new PDO($c['db_dsn'], $c['db_user'], $c['db_pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function e(string|int|float|null $s): string
{
    return htmlspecialchars((string)($s ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function kr(string|float|null $v): string
{
    return $v === null ? '–' : number_format((float)$v, 0, ',', "\u{00A0}") . "\u{00A0}kr";
}

function type_label(string $t): string
{
    return TYPES[$t] ?? $t;
}

function vintage_label(?int $v): string
{
    return $v ? (string)$v : 'NV';
}

/** Status för drickfönstret: [nyckel, svensk etikett]. */
function window_status(?int $begin, ?int $end): array
{
    $y = (int)date('Y');
    if ($end && $end < $y)        return ['past', 'Passerat'];
    if ($end && $end === $y)      return ['last', 'Sista året'];
    if ($end && $end === $y + 1)  return ['soon', 'Drick snart'];
    if ($begin && $begin > $y)    return ['young', 'Vänta'];
    if ($begin || $end)           return ['ready', 'Drick nu'];
    return ['none', ''];
}

function window_text(?int $begin, ?int $end): string
{
    if ($begin && $end) return "{$begin}–{$end}";
    if ($begin) return "från $begin";
    if ($end) return "till $end";
    return 'okänt';
}

function stars(?int $n): string
{
    if (!$n) return '';
    return '<span class="stars" aria-label="' . $n . ' av 5">' . str_repeat('★', $n)
        . '<span class="off">' . str_repeat('★', 5 - $n) . '</span></span>';
}

function sv_date(string $ymd): string
{
    static $m = ['', 'jan', 'feb', 'mar', 'apr', 'maj', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec'];
    [$y, $mo, $d] = array_map('intval', explode('-', $ymd));
    return "$d {$m[$mo]} $y";
}

/** Alla platser som används, för förslag i formulär. */
function known_locations(): array
{
    return q("SELECT DISTINCT location FROM vin_bottles WHERE location IS NOT NULL AND location <> '' ORDER BY location")
        ->fetchAll(PDO::FETCH_COLUMN);
}
