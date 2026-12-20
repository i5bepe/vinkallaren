<?php
// Importerar en CellarTracker-export ("My Cellar.csv").
//   php bin/import.php "csv/My Cellar.csv"
// Kan köras om: befintliga viner (samma iWine) får uppdaterade uppgifter,
// men deras flaskor rörs inte. Nya viner läggs till med sina flaskor.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('Endast kommandorad.');
}
require __DIR__ . '/../web/app/bootstrap.php';

$file = $argv[1] ?? __DIR__ . '/../csv/My Cellar.csv';
$raw = @file_get_contents($file);
if ($raw === false) {
    fwrite(STDERR, "Kan inte läsa $file\n");
    exit(1);
}
// CellarTracker exporterar i Windows-1252.
if (!mb_check_encoding($raw, 'UTF-8')) {
    $raw = iconv('CP1252', 'UTF-8//TRANSLIT', $raw);
}
$raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);

$fh = fopen('php://temp', 'r+');
fwrite($fh, $raw);
rewind($fh);
$head = fgetcsv($fh, null, ',', '"', '');

const COUNTRIES = [
    'France' => 'Frankrike', 'Italy' => 'Italien', 'Spain' => 'Spanien', 'Germany' => 'Tyskland',
    'Austria' => 'Österrike', 'Sweden' => 'Sverige', 'Portugal' => 'Portugal', 'Argentina' => 'Argentina',
    'Chile' => 'Chile', 'USA' => 'USA', 'Australia' => 'Australien', 'New Zealand' => 'Nya Zeeland',
    'South Africa' => 'Sydafrika', 'Hungary' => 'Ungern', 'Greece' => 'Grekland', 'Switzerland' => 'Schweiz',
    'Lebanon' => 'Libanon', 'Georgia' => 'Georgien', 'England' => 'England', 'Slovenia' => 'Slovenien',
    'Croatia' => 'Kroatien', 'Uruguay' => 'Uruguay',
];

$txt = function (?string $v): ?string {
    $v = trim((string)$v);
    return ($v === '' || strcasecmp($v, 'Unknown') === 0) ? null : $v;
};
$num = function (?string $v): ?string {
    $v = str_replace(',', '.', trim((string)$v));
    return (is_numeric($v) && (float)$v > 0) ? number_format((float)$v, 2, '.', '') : null;
};
$year = function (?string $v): ?int {
    $v = (int)$v;
    return ($v >= 1800 && $v <= 2200) ? $v : null; // 1001 = NV, 9999 = okänt
};
$type = function (string $t, string $category): string {
    $rose = stripos($t, 'Ros') !== false;
    if (stripos($t, 'Sparkling') !== false) return $rose ? 'sparkling_rose' : 'sparkling';
    if (stripos($t, 'Fortified') !== false || stripos($category, 'Fortified') !== false) return 'fortified';
    if (stripos($t, 'Sweet') !== false || stripos($t, 'Dessert') !== false) return 'sweet';
    if ($rose) return 'rose';
    if (stripos($t, 'Orange') !== false) return 'orange';
    if (stripos($t, 'White') !== false) return 'white';
    return 'red';
};

$new = $updated = $bottles = 0;
db()->beginTransaction();
while (($row = fgetcsv($fh, null, ',', '"', '')) !== false) {
    if (count($row) !== count($head)) {
        continue;
    }
    $r = array_combine($head, $row);
    $ctId = (int)$r['iWine'];
    if (!$ctId || $txt($r['Wine']) === null) {
        continue;
    }
    $country = $txt($r['Country']);
    $f = [
        'name'            => $txt($r['Wine']),
        'producer'        => $txt($r['Producer']),
        'vintage'         => $year($r['Vintage']),
        'type'            => $type($r['Type'], $r['Category'] ?? ''),
        'size'            => $txt($r['Size']) ?? '750ml',
        'varietal'        => $txt($r['Varietal']),
        'designation'     => $txt($r['Designation']),
        'vineyard'        => $txt($r['Vineyard']),
        'country'         => $country !== null ? (COUNTRIES[$country] ?? $country) : null,
        'region'          => $txt($r['Region']),
        'subregion'       => $txt($r['SubRegion']),
        'appellation'     => $txt($r['Appellation']),
        'begin_consume'   => $year($r['BeginConsume']),
        'end_consume'     => $year($r['EndConsume']),
        'window_source'   => $txt($r['WindowSource']),
        'est_value'       => $num($r['Value']),
        'currency'        => $txt($r['Currency']) ?? 'SEK',
        'community_score' => $num($r['CScore']),
    ];
    $price = $num($r['Price']);
    if ($price !== null) {
        $f['price_paid'] = $price; // skriv aldrig över ett eget pris med tomt
    }

    $existing = q('SELECT id FROM vin_wines WHERE ct_id = ?', [$ctId])->fetchColumn();
    if ($existing) {
        $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($f)));
        q("UPDATE vin_wines SET $set WHERE id = ?", [...array_values($f), $existing]);
        $updated++;
        continue;
    }
    $f['ct_id'] = $ctId;
    $cols = implode(', ', array_keys($f));
    $marks = implode(', ', array_fill(0, count($f), '?'));
    q("INSERT INTO vin_wines ($cols) VALUES ($marks)", array_values($f));
    $wineId = (int)db()->lastInsertId();
    $qty = max(0, (int)$r['Quantity']);
    $st = db()->prepare('INSERT INTO vin_bottles (wine_id, added_on) VALUES (?, CURDATE())');
    for ($i = 0; $i < $qty; $i++) {
        $st->execute([$wineId]);
    }
    $new++;
    $bottles += $qty;
}
db()->commit();

echo "Nya viner: $new ($bottles flaskor). Uppdaterade: $updated.\n";
