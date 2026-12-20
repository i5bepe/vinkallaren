<?php
// Hämtar AI-profiler (stil, servering, matförslag) för viner som saknar en.
//   php bin/enrich.php            alla viner utan profil
//   php bin/enrich.php --all      gör om alla
//   php bin/enrich.php --limit=8  högst åtta viner (bra för att prova)
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('Endast kommandorad.');
}
require __DIR__ . '/../web/app/bootstrap.php';
require __DIR__ . '/../web/app/ai.php';

$opts = getopt('', ['all', 'limit:']);
$sql = isset($opts['all'])
    ? 'SELECT w.* FROM vin_wines w ORDER BY w.id'
    : 'SELECT w.* FROM vin_wines w LEFT JOIN vin_wine_ai a ON a.wine_id = w.id WHERE a.wine_id IS NULL ORDER BY w.id';
$wines = q($sql)->fetchAll();
if (isset($opts['limit'])) {
    $wines = array_slice($wines, 0, max(1, (int)$opts['limit']));
}
if (!$wines) {
    echo "Alla viner har redan en profil.\n";
    exit(0);
}

$in = $out = $saved = 0;
$cost = 0.0;
foreach (array_chunk($wines, 8) as $n => $chunk) {
    try {
        $r = ai_enrich($chunk);
    } catch (AiException $e) {
        fwrite(STDERR, 'Omgång ' . ($n + 1) . ': ' . $e->getMessage() . "\n");
        continue;
    }
    $in += $r['in'];
    $out += $r['out'];
    $saved += $r['saved'];
    $cost += $r['cost'];
    echo "Omgång " . ($n + 1) . ": {$r['saved']} av " . count($chunk) . " viner\n";
}
echo "Klart: $saved av " . count($wines) . " profiler sparade med " . ai_model() . ". Tokens: $in in, $out ut."
    . ($cost > 0 ? sprintf(' Kostnad: %.3f USD.', $cost) : '') . "\n";
exit($saved === count($wines) ? 0 : 1);
