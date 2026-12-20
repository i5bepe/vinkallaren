<?php
declare(strict_types=1);

// AI via Requesty (https://requesty.ai), en gateway med OpenAI-kompatibelt API.
// Modellen väljs med ai_model i config.php, t.ex. "anthropic/claude-opus-5-5"
// eller "openai/gpt-4o-mini". Lista: php bin/models.php

const AI_DEFAULT_MODEL = 'anthropic/claude-opus-5-5';
const AI_DEFAULT_URL = 'https://router.requesty.ai/v1';

class AiException extends RuntimeException
{
}

function ai_enabled(): bool
{
    return (config()['requesty_key'] ?? '') !== '';
}

function ai_model(): string
{
    $m = trim((string)(config()['ai_model'] ?? ''));
    return $m !== '' ? $m : AI_DEFAULT_MODEL;
}

/** Ett POST-anrop till chat/completions. Returnerar [statuskod, avkodad JSON eller null]. */
function ai_post(array $body): array
{
    $url = rtrim((string)(config()['ai_base_url'] ?? '') ?: AI_DEFAULT_URL, '/') . '/chat/completions';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . config()['requesty_key'],
            'Content-Type: application/json',
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 110,
    ]);
    $raw = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($raw === false) {
        error_log('Vinkällaren AI: ' . $err);
        throw new AiException('Kunde inte nå AI-tjänsten. Försök igen.');
    }
    $json = json_decode((string)$raw, true);
    return [$status, is_array($json) ? $json : null];
}

/**
 * Ett anrop som svarar med JSON enligt $schema. Kastar AiException med ett
 * svenskt felmeddelande som går att visa för användaren.
 *
 * @param string|list<array<string,mixed>> $user text, eller innehållsdelar (t.ex. bild + text)
 * @return array{data: array<string,mixed>, in: int, out: int, cost: float}
 */
function ai_json(string $system, string|array $user, string $name, array $schema, int $maxTokens = 16000): array
{
    if (!ai_enabled()) {
        throw new AiException('Ingen AI-nyckel är konfigurerad (requesty_key i config.php).');
    }
    @set_time_limit(150);
    $body = [
        'model'      => ai_model(),
        'max_tokens' => $maxTokens,
        'messages'   => [
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => $user],
        ],
        'response_format' => [
            'type' => 'json_schema',
            'json_schema' => ['name' => $name, 'strict' => true, 'schema' => $schema],
        ],
    ];
    $effort = trim((string)(config()['ai_effort'] ?? ''));
    if ($effort !== '') {
        $body['reasoning_effort'] = $effort;
    }

    [$status, $json] = ai_post($body);
    if ($status === 400) {
        // Modellen stöder kanske inte JSON-schema: försök med vanligt JSON-läge och schemat i texten.
        error_log('Vinkällaren AI: 400 med json_schema (' . ($json['error']['message'] ?? '') . '), provar json_object');
        $body['response_format'] = ['type' => 'json_object'];
        $body['messages'][0]['content'] = $system . "\n\nSvara med enbart ett JSON-objekt som följer detta JSON-schema:\n"
            . json_encode($schema, JSON_UNESCAPED_UNICODE);
        [$status, $json] = ai_post($body);
    }
    if ($status !== 200 || $json === null) {
        error_log("Vinkällaren AI: HTTP $status " . ($json['error']['message'] ?? ''));
        throw new AiException(match (true) {
            $status === 401, $status === 403 => 'AI-nyckeln godkändes inte, eller så får den inte använda modellen ' . ai_model() . '.',
            $status === 402 => 'Saldot hos AI-tjänsten är slut.',
            $status === 404 => 'AI-modellen ' . ai_model() . ' finns inte. Kontrollera ai_model i config.php.',
            $status === 429 => 'AI-tjänsten är upptagen just nu. Försök igen om en stund.',
            default         => "AI-tjänsten svarade med ett fel ($status).",
        });
    }

    $choice = $json['choices'][0] ?? [];
    if (($choice['finish_reason'] ?? '') === 'length') {
        throw new AiException('AI-svaret blev för långt och klipptes av.');
    }
    $text = $choice['message']['content'] ?? '';
    if (is_array($text)) { // vissa modeller svarar med innehållsdelar
        $text = implode('', array_map(fn($part) => is_array($part) ? (string)($part['text'] ?? '') : (string)$part, $text));
    }
    // Tål kodstaket runt svaret.
    $text = preg_replace('/^\s*```(?:json)?\s*|\s*```\s*$/', '', (string)$text);
    $data = json_decode((string)$text, true);
    if (!is_array($data)) {
        throw new AiException('AI-svaret gick inte att tolka.');
    }
    $usage = $json['usage'] ?? [];
    return [
        'data' => $data,
        'in'   => (int)($usage['prompt_tokens'] ?? 0),
        'out'  => (int)($usage['completion_tokens'] ?? 0),
        'cost' => (float)($usage['cost'] ?? 0),
    ];
}

// ---------------------------------------------------------------- Vinprofil

const PROFILE_SYSTEM = <<<'TXT'
Du är en kunnig sommelier som skriver korta vinprofiler på svenska till en privat vinkällarapp.
Ägaren använder profilerna för att förstå vad som finns i källaren och välja vin till maten.

För varje vin du får ska du ge en profil. Utgå från det du vet om just det vinet och den årgången.
När du inte känner till det specifika vinet bygger du profilen på producent, druva, ursprung och
årgång, och sätter confidence till "low" eller "medium". Hitta inte på detaljer om lagring,
utmärkelser eller druvsammansättning som du inte är säker på.

Fälten:
- grapes: druvan eller blandningen på svenska, så som en svensk vinkännare skulle skriva den.
  Exempel: "Tempranillo", "Rhôneblandning (Grenache, Syrah, Mourvèdre)", "Bordeauxblandning",
  "Champagneblandning". Skriv ut druvorna i en blandning bara när du vet dem.
- style: en eller två meningar om hur vinet smakar och känns. Konkret och utan säljspråk.
- body, tannin, acidity, sweetness: heltal 1–5, där 1 är lägst och 5 högst. Vita och mousserande
  viner har normalt tannin 1. Torra viner har sweetness 1.
- serve_temp: serveringstemperatur, till exempel "16–18 °C".
- decant: kort råd, till exempel "Dekantera en timme före" eller "Behövs inte".
- pairings: fyra till sex maträtter eller råvaror som passar, på svenska och gärna sådant som lagas
  i ett svenskt hem. Varje post kort, till exempel "Grillad lammrack" eller "Lagrad hårdost".
- confidence: "high" när du känner vinet väl, "medium" när du känner producenten eller stilen,
  "low" när du bara går på druva och ursprung.

Svara med exakt en profil per vin och använd vinets id oförändrat.
TXT;

function profile_schema(): array
{
    $level = ['type' => 'integer', 'description' => 'Heltal 1–5'];
    return [
        'type' => 'object',
        'properties' => [
            'wines' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'id'         => ['type' => 'integer'],
                        'grapes'     => ['type' => 'string'],
                        'style'      => ['type' => 'string'],
                        'body'       => $level,
                        'tannin'     => $level,
                        'acidity'    => $level,
                        'sweetness'  => $level,
                        'serve_temp' => ['type' => 'string'],
                        'decant'     => ['type' => 'string'],
                        'pairings'   => ['type' => 'array', 'items' => ['type' => 'string']],
                        'confidence' => ['type' => 'string', 'enum' => ['high', 'medium', 'low']],
                    ],
                    'required' => ['id', 'grapes', 'style', 'body', 'tannin', 'acidity', 'sweetness',
                                   'serve_temp', 'decant', 'pairings', 'confidence'],
                    'additionalProperties' => false,
                ],
            ],
        ],
        'required' => ['wines'],
        'additionalProperties' => false,
    ];
}

/** Vinets fakta så som de skickas till modellen. */
function wine_facts(array $w): array
{
    return array_filter([
        'id'          => (int)$w['id'],
        'vin'         => $w['name'],
        'producent'   => $w['producer'],
        'årgång'      => $w['vintage'] !== null ? (int)$w['vintage'] : 'utan årgång',
        'typ'         => type_label($w['type']),
        'druva'       => $w['varietal'],
        'land'        => $w['country'],
        'region'      => $w['region'],
        'underregion' => $w['subregion'],
        'appellation' => $w['appellation'],
        'beteckning'  => $w['designation'],
        'vingård'     => $w['vineyard'],
    ], fn($v) => $v !== null && $v !== '');
}

/**
 * Hämtar och sparar profiler för de givna vinerna (helst högst tio åt gången).
 *
 * @param list<array<string,mixed>> $wines rader ur wines
 * @return array{saved: int, in: int, out: int, cost: float}
 */
function ai_enrich(array $wines): array
{
    if (!$wines) {
        return ['saved' => 0, 'in' => 0, 'out' => 0, 'cost' => 0.0];
    }
    $facts = array_map('wine_facts', $wines);
    $res = ai_json(
        PROFILE_SYSTEM,
        "Ge en profil för vart och ett av dessa viner:\n\n"
            . json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        'vinprofiler',
        profile_schema(),
    );
    $valid = array_flip(array_map(fn($w) => (int)$w['id'], $wines));
    $saved = 0;
    foreach ($res['data']['wines'] ?? [] as $p) {
        $id = (int)($p['id'] ?? 0);
        if (!isset($valid[$id])) {
            continue;
        }
        unset($p['id']);
        foreach (['body', 'tannin', 'acidity', 'sweetness'] as $k) {
            $p[$k] = max(1, min(5, (int)($p[$k] ?? 1)));
        }
        $p['pairings'] = array_values(array_filter(array_map('strval', (array)($p['pairings'] ?? []))));
        q('REPLACE INTO vin_wine_ai (wine_id, profile, model) VALUES (?, ?, ?)', [
            $id, json_encode($p, JSON_UNESCAPED_UNICODE), mb_substr(ai_model(), 0, 60),
        ]);
        $saved++;
    }
    return ['saved' => $saved, 'in' => $res['in'], 'out' => $res['out'], 'cost' => $res['cost']];
}

function wine_profile(int $wineId): ?array
{
    $json = q('SELECT profile FROM vin_wine_ai WHERE wine_id = ?', [$wineId])->fetchColumn();
    $p = $json ? json_decode((string)$json, true) : null;
    return is_array($p) ? $p : null;
}

// ------------------------------------------------------------------- Middag

const PAIR_SYSTEM = <<<'TXT'
Du är sommelier åt ägaren av en privat vinkällare och hjälper till att välja vin till maten.
Du får veta vad som ska ätas och väljer bland flaskorna som faktiskt finns i källaren, listade nedan.

Välj de två eller tre viner som passar bäst, det bästa först. Tänk på rättens tyngd, fett, syra,
sötma, hetta och tillagning, och på vad som dominerar smaken (ofta såsen snarare än köttet).
Om inget i källaren passar riktigt bra säger du det ärligt i summary och föreslår det minst dåliga.

Väg också in källaren:
- Status "Drick nu", "Drick snart", "Sista året" och "Passerat" betyder att vinet är moget att
  öppnas. Viner med "Sista året" eller "Passerat" bör drickas upp, så välj gärna ett sådant när det
  passar rätten ungefär lika bra som alternativen.
- Status "Vänta" betyder att vinet är för ungt. Föreslå det bara om det passar klart bäst, och säg
  då att det vinner på att luftas eller sparas.
- När två viner passar lika bra väljer du det som det finns flest flaskor av, så att enstaka
  flaskor sparas till tillfällen där de gör mest nytta.
- Vid vardagsmat väljer du hellre ett enklare vin än källarens dyraste flaska. Värdet står i kronor.

Skriv på svenska, direkt till ägaren, kort och konkret:
- summary: en eller två meningar om vad rätten kräver av vinet.
- reason: en eller två meningar om varför just det vinet passar rätten.
- tip: ett kort serveringsråd (temperatur, luftning) eller en tom sträng om inget särskilt behövs.

Använd vinernas id exakt som de står i listan. Föreslå aldrig ett vin som inte finns i listan.
TXT;

function pair_schema(): array
{
    return [
        'type' => 'object',
        'properties' => [
            'summary' => ['type' => 'string'],
            'picks' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'wine_id' => ['type' => 'integer'],
                        'reason'  => ['type' => 'string'],
                        'tip'     => ['type' => 'string'],
                    ],
                    'required' => ['wine_id', 'reason', 'tip'],
                    'additionalProperties' => false,
                ],
            ],
        ],
        'required' => ['summary', 'picks'],
        'additionalProperties' => false,
    ];
}

/** Källaren som text till modellen: en rad per vin som har flaskor kvar. */
function cellar_for_ai(): array
{
    $rows = q("
        SELECT w.*, COUNT(b.id) AS qty, a.profile
        FROM vin_wines w
        JOIN vin_bottles b ON b.wine_id = w.id AND b.consumed_on IS NULL
        LEFT JOIN vin_wine_ai a ON a.wine_id = w.id
        GROUP BY w.id
        ORDER BY w.id
    ")->fetchAll();
    $list = [];
    foreach ($rows as $w) {
        $p = $w['profile'] ? json_decode($w['profile'], true) : [];
        [, $status] = window_status(
            $w['begin_consume'] !== null ? (int)$w['begin_consume'] : null,
            $w['end_consume'] !== null ? (int)$w['end_consume'] : null
        );
        $value = $w['price_paid'] ?? $w['est_value'];
        $list[] = array_filter([
            'id'      => (int)$w['id'],
            'vin'     => $w['name'],
            'årgång'  => $w['vintage'] !== null ? (int)$w['vintage'] : 'utan årgång',
            'typ'     => type_label($w['type']),
            'druva'   => $p['grapes'] ?? $w['varietal'],
            'ursprung' => implode(', ', array_filter([$w['appellation'] ?? $w['region'], $w['country']])),
            'flaskor' => (int)$w['qty'],
            'status'  => $status ?: 'Okänt drickfönster',
            'värde_kr' => $value !== null ? (int)round((float)$value) : null,
            'stil'    => $p['style'] ?? null,
            'profil'  => $p ? sprintf('fyllighet %d, strävhet %d, syra %d, sötma %d',
                $p['body'] ?? 0, $p['tannin'] ?? 0, $p['acidity'] ?? 0, $p['sweetness'] ?? 0) : null,
        ], fn($v) => $v !== null && $v !== '');
    }
    return $list;
}

/** Frågar efter vin till en rätt, sparar svaret och returnerar dess id i pairings. */
function ai_pair(string $dish): int
{
    $cellar = cellar_for_ai();
    if (!$cellar) {
        throw new AiException('Källaren är tom, det finns inget att välja bland.');
    }
    $res = ai_json(
        PAIR_SYSTEM . "\n\nKällaren just nu (år " . date('Y') . "):\n"
            . json_encode($cellar, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
        "Vad ska jag dricka till det här?\n\n" . $dish,
        'vinforslag',
        pair_schema(),
    );
    $valid = array_flip(array_column($cellar, 'id'));
    $picks = [];
    foreach ($res['data']['picks'] ?? [] as $p) {
        $id = (int)($p['wine_id'] ?? 0);
        if (isset($valid[$id]) && !isset($picks[$id])) {
            $picks[$id] = ['wine_id' => $id, 'reason' => (string)$p['reason'], 'tip' => (string)$p['tip']];
        }
    }
    if (!$picks) {
        throw new AiException('AI-svaret innehöll inga viner från källaren. Försök igen.');
    }
    q('INSERT INTO vin_pairings (dish, result) VALUES (?, ?)', [
        $dish,
        json_encode(['summary' => (string)($res['data']['summary'] ?? ''), 'picks' => array_values($picks)],
            JSON_UNESCAPED_UNICODE),
    ]);
    return (int)db()->lastInsertId();
}

// ----------------------------------------------------------- Etikettskanning

const SCAN_SYSTEM = <<<'TXT'
Du hjälper ägaren av en privat vinkällare att lägga in en ny flaska utifrån ett foto av etiketten.
Uppgifterna hamnar i ett formulär som ägaren kontrollerar innan något sparas.

Läs av etiketten och fyll i fälten. Det som står på etiketten går före det du tror dig veta.
Det som inte står där får du fylla i när det följer säkert av det som står: land och region av
appellationen, typ av vin, och druvan när appellationen eller vinet har en given druva eller
blandning. Lämna hellre ett fält tomt än att gissa.

Fälten:
- readable: true om bilden visar en vinetikett som går att läsa, annars false. Vid false lämnar du
  övriga textfält tomma och tal på 0.
- name: producent följt av vinets namn, så som vinet brukar skrivas i en vinlista, utan årgång.
  Exempel: "Marqués de Murrieta Rioja Reserva".
- producer: producenten.
- vintage: årgången som heltal, eller 0 om vinet saknar årgång eller den inte syns.
- type: en av red, white, rose, sparkling, sparkling_rose, orange, sweet, fortified.
- varietal: druvan eller blandningen på svenska, till exempel "Tempranillo" eller "Bordeauxblandning".
- country: landet på svenska, till exempel "Frankrike".
- region och appellation: som de brukar skrivas, till exempel "Piemonte" och "Barolo".
- begin_consume och end_consume: din bedömning av mellan vilka år vinet är som bäst, som årtal.
  0 om du inte kan bedöma det, till exempel när årgången saknas.
- price_sek: ungefärligt butikspris per flaska i Sverige i kronor, som heltal. 0 om du inte har
  en rimlig uppfattning. Det visas för ägaren som en uppskattning.
- comment: en kort mening på svenska om något ägaren bör kontrollera, till exempel att årgången
  var svår att läsa. Tom sträng om inget särskilt.
TXT;

function scan_schema(): array
{
    $str = ['type' => 'string'];
    $int = ['type' => 'integer'];
    $props = [
        'readable' => ['type' => 'boolean'], 'name' => $str, 'producer' => $str, 'vintage' => $int,
        'type' => ['type' => 'string', 'enum' => array_keys(TYPES)],
        'varietal' => $str, 'country' => $str, 'region' => $str, 'appellation' => $str,
        'begin_consume' => $int, 'end_consume' => $int, 'price_sek' => $int, 'comment' => $str,
    ];
    return ['type' => 'object', 'properties' => $props, 'required' => array_keys($props), 'additionalProperties' => false];
}

/**
 * Läser en vinetikett. $dataUrl är en bild som data-URL (JPEG, PNG eller WebP).
 * Returnerar fält som passar formuläret för nytt vin; tomma värden är utelämnade.
 */
function ai_scan_label(string $dataUrl): array
{
    if (!preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/]+=*)$#', $dataUrl, $m)) {
        throw new AiException('Bilden gick inte att läsa. Prova att fota etiketten igen.');
    }
    if (strlen($dataUrl) > 6_000_000) {
        throw new AiException('Bilden är för stor.');
    }
    $bytes = base64_decode($m[2], true);
    if ($bytes === false || @getimagesizefromstring($bytes) === false) {
        throw new AiException('Bilden gick inte att läsa. Prova att fota etiketten igen.');
    }
    $res = ai_json(
        SCAN_SYSTEM,
        [
            ['type' => 'image_url', 'image_url' => ['url' => $dataUrl]],
            ['type' => 'text', 'text' => 'Här är etiketten. Året är ' . date('Y') . '.'],
        ],
        'vinetikett',
        scan_schema(),
        4000,
    );
    $d = $res['data'];
    if (empty($d['readable']) || trim((string)($d['name'] ?? '')) === '') {
        throw new AiException('Jag kunde inte läsa någon vinetikett på bilden. Prova igen med etiketten rakt framifrån och i bra ljus.');
    }
    $year = fn($v) => ((int)$v >= 1800 && (int)$v <= 2200) ? (int)$v : null;
    $text = fn($v, int $max) => ($t = trim((string)$v)) !== '' ? mb_substr($t, 0, $max) : null;
    $price = (int)($d['price_sek'] ?? 0);
    return array_filter([
        'name'          => $text($d['name'], 255),
        'producer'      => $text($d['producer'] ?? '', 255),
        'vintage'       => $year($d['vintage'] ?? 0),
        'type'          => isset(TYPES[$d['type'] ?? '']) ? $d['type'] : 'red',
        'varietal'      => $text($d['varietal'] ?? '', 120),
        'country'       => $text($d['country'] ?? '', 80),
        'region'        => $text($d['region'] ?? '', 120),
        'appellation'   => $text($d['appellation'] ?? '', 160),
        'begin_consume' => $year($d['begin_consume'] ?? 0),
        'end_consume'   => $year($d['end_consume'] ?? 0),
        'est_value'     => ($price > 0 && $price < 1_000_000) ? $price : null,
        'comment'       => $text($d['comment'] ?? '', 300),
    ], fn($v) => $v !== null);
}
