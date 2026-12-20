<?php
// Listar modeller hos Requesty som kan användas som ai_model i config.php.
//   php bin/models.php            modeller som stöder JSON-schema (det appen behöver)
//   php bin/models.php claude     filtrera på text i modellens id
// Kolumnerna: id, pris per miljon tokens in/ut i USD, och om modellen kan läsa bilder.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit('Endast kommandorad.');
}
require __DIR__ . '/../web/app/bootstrap.php';
require __DIR__ . '/../web/app/ai.php';

$filter = strtolower($argv[1] ?? '');
$url = rtrim((string)(config()['ai_base_url'] ?? '') ?: AI_DEFAULT_URL, '/') . '/models';
$ch = curl_init($url);
$headers = ai_enabled() ? ['Authorization: Bearer ' . config()['requesty_key']] : [];
curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_HTTPHEADER => $headers]);
$json = json_decode((string)curl_exec($ch), true);
$status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);
if ($status !== 200 || !is_array($json)) {
    fwrite(STDERR, "Kunde inte hämta modellistan (HTTP $status).\n");
    exit(1);
}

$rows = [];
foreach ($json['data'] ?? [] as $m) {
    $id = (string)($m['id'] ?? '');
    if (empty($m['supports_output_json_schema']) || ($filter !== '' && !str_contains(strtolower($id), $filter))) {
        continue;
    }
    $rows[$id] = sprintf('%-52s %8.2f %8.2f  %s', $id,
        (float)($m['input_price'] ?? 0) * 1e6, (float)($m['output_price'] ?? 0) * 1e6,
        !empty($m['supports_vision_inline']) ? 'bild' : '');
}
ksort($rows);
printf("%-52s %8s %8s\n", 'modell', 'in', 'ut');
echo implode("\n", $rows), "\n", count($rows), " modeller. Nuvarande ai_model: ", ai_model(), "\n";
