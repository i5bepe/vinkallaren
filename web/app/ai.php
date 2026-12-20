<?php
declare(strict_types=1);

require_once __DIR__ . '/vendor/autoload.php';

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use GuzzleHttp\Client as GuzzleClient;

const AI_MODEL = 'claude-opus-5-5';

class AiException extends RuntimeException
{
}

function ai_enabled(): bool
{
    return (config()['anthropic_key'] ?? '') !== '';
}

function ai_client(): Client
{
    static $client;
    return $client ??= new Client(
        apiKey: config()['anthropic_key'],
        requestOptions: ['transporter' => new GuzzleClient(['timeout' => 110.0, 'connect_timeout' => 10.0])],
    );
}

/**
 * Ett anrop som svarar med JSON enligt $schema. Kastar AiException med ett
 * svenskt felmeddelande som går att visa för användaren.
 *
 * @param list<array<string,mixed>> $system
 * @param string|list<array<string,mixed>> $user text, eller innehållsblock (t.ex. bild + text)
 * @return array{data: array<string,mixed>, in: int, out: int}
 */
function ai_json(array $system, string|array $user, array $schema, string $effort = 'medium', int $maxTokens = 16000): array
{
    if (!ai_enabled()) {
        throw new AiException('Ingen AI-nyckel är konfigurerad (anthropic_key i config.php).');
    }
    @set_time_limit(150);
    try {
        $msg = ai_client()->beta->messages->create(
            model: AI_MODEL,
            maxTokens: $maxTokens,
            system: $system,
            messages: [['role' => 'user', 'content' => $user]],
            outputConfig: [
                'effort' => $effort,
                'format' => ['type' => 'json_schema', 'schema' => $schema],
            ],
            // Om modellen avböjer av policyskäl försöker servern med en reservmodell.
            fallbacks: 'default',
            betas: ['server-side-fallback-2026-07-01'],
        );
    } catch (APIStatusException $e) {
        $type = method_exists($e, 'getType') ? (string)$e->getType() : '';
        throw new AiException(match ($type) {
            'authentication_error', 'permission_error' => 'AI-nyckeln godkändes inte. Kontrollera anthropic_key i config.php.',
            'rate_limit_error', 'overloaded_error'     => 'AI-tjänsten är upptagen just nu. Försök igen om en stund.',
            default                                    => 'AI-tjänsten svarade med ett fel' . ($type ? " ($type)." : '.'),
        }, 0, $e);
    } catch (APIConnectionException $e) {
        throw new AiException('Kunde inte nå AI-tjänsten. Försök igen.', 0, $e);
    }

    if ($msg->stopReason === 'refusal') {
        throw new AiException('AI-tjänsten avböjde frågan.');
    }
    if ($msg->stopReason === 'max_tokens') {
        throw new AiException('AI-svaret blev för långt och klipptes av.');
    }
    $text = '';
    foreach ($msg->content as $block) {
        if ($block->type === 'text') {
            $text .= $block->text;
        }
    }
    $data = json_decode($text, true);
    if (!is_array($data)) {
        throw new AiException('AI-svaret gick inte att tolka.');
    }
    return ['data' => $data, 'in' => (int)$msg->usage->inputTokens, 'out' => (int)$msg->usage->outputTokens];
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
    $level = ['type' => 'integer', 'enum' => [1, 2, 3, 4, 5]];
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
 * @return array{saved: int, in: int, out: int}
 */
function ai_enrich(array $wines): array
{
    if (!$wines) {
        return ['saved' => 0, 'in' => 0, 'out' => 0];
    }
    $facts = array_map('wine_facts', $wines);
    $res = ai_json(
        [['type' => 'text', 'text' => PROFILE_SYSTEM]],
        "Ge en profil för vart och ett av dessa viner:\n\n"
            . json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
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
        q('REPLACE INTO vin_wine_ai (wine_id, profile, model) VALUES (?, ?, ?)', [
            $id, json_encode($p, JSON_UNESCAPED_UNICODE), AI_MODEL,
        ]);
        $saved++;
    }
    return ['saved' => $saved, 'in' => $res['in'], 'out' => $res['out']];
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
        [
            ['type' => 'text', 'text' => PAIR_SYSTEM],
            [
                'type' => 'text',
                'text' => "Källaren just nu (år " . date('Y') . "):\n"
                    . json_encode($cellar, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                'cacheControl' => ['type' => 'ephemeral'],
            ],
        ],
        "Vad ska jag dricka till det här?\n\n" . $dish,
        pair_schema(),
        'low',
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
