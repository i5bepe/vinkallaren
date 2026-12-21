<?php
declare(strict_types=1);

function post_str(string $key, int $max = 255): ?string
{
    $v = trim((string)($_POST[$key] ?? ''));
    return $v === '' ? null : mb_substr($v, 0, $max);
}

function post_year(string $key): ?int
{
    $v = (int)($_POST[$key] ?? 0);
    return ($v >= 1800 && $v <= 2200) ? $v : null;
}

function post_money(string $key): ?string
{
    $v = str_replace([' ', "\u{00A0}", ','], ['', '', '.'], trim((string)($_POST[$key] ?? '')));
    return ($v !== '' && is_numeric($v) && (float)$v >= 0) ? number_format((float)$v, 2, '.', '') : null;
}

function post_date(string $key): string
{
    $v = (string)($_POST[$key] ?? '');
    $d = DateTime::createFromFormat('!Y-m-d', $v);
    return ($d && $d->format('Y-m-d') === $v) ? $v : date('Y-m-d');
}

/** En plats ur listan över platser, eller null. Minns valet som förval till nästa gång. */
function post_place(string $key): ?string
{
    $v = trim((string)($_POST[$key] ?? ''));
    foreach (places() as $name) {
        if ($name === $v) {
            $_SESSION['last_place'] = $name;
            return $name;
        }
    }
    return null;
}

/** Utför en POST-åtgärd och returnerar adressen att gå vidare till. */
function handle_action(string $action): string
{
    switch ($action) {
        case 'drink': {
            $id = (int)($_POST['bottle_id'] ?? 0);
            $b = q('SELECT wine_id FROM vin_bottles WHERE id = ? AND consumed_on IS NULL', [$id])->fetch();
            if (!$b) {
                flash('Flaskan hittades inte.');
                return '?';
            }
            $rating = (int)($_POST['rating'] ?? 0);
            q('UPDATE vin_bottles SET consumed_on = ?, rating = ?, note = ? WHERE id = ?', [
                post_date('date'),
                ($rating >= 1 && $rating <= 5) ? $rating : null,
                post_str('note', 2000),
                $id,
            ]);
            flash('Skål! Flaskan är noterad som drucken.');
            return '?p=wine&id=' . $b['wine_id'];
        }

        case 'undrink': {
            $id = (int)($_POST['bottle_id'] ?? 0);
            q('UPDATE vin_bottles SET consumed_on = NULL, rating = NULL, note = NULL WHERE id = ?', [$id]);
            flash('Flaskan är tillbaka i källaren.');
            return '?p=history';
        }

        case 'add_bottles': {
            $wineId = (int)($_POST['wine_id'] ?? 0);
            if (!q('SELECT 1 FROM vin_wines WHERE id = ?', [$wineId])->fetch()) {
                return '?';
            }
            $n = max(1, min(60, (int)($_POST['count'] ?? 1)));
            add_bottles($wineId, $n, post_place('location'));
            flash($n === 1 ? 'En flaska tillagd.' : "$n flaskor tillagda.");
            return '?p=wine&id=' . $wineId;
        }

        case 'bottles': {
            $wineId = (int)($_POST['wine_id'] ?? 0);
            $remove = array_map('intval', (array)($_POST['remove'] ?? []));
            // "Alla flaskor" flyttar hela vinet på en gång och går före valen per flaska.
            $all = (string)($_POST['all'] ?? '__keep');
            $allPlace = $all !== '__keep' ? post_place('all') : null;
            foreach ((array)($_POST['loc'] ?? []) as $bottleId => $loc) {
                $bottleId = (int)$bottleId;
                if (in_array($bottleId, $remove, true)) {
                    q('DELETE FROM vin_bottles WHERE id = ? AND wine_id = ? AND consumed_on IS NULL', [$bottleId, $wineId]);
                    continue;
                }
                $loc = trim((string)$loc);
                if ($all !== '__keep') {
                    $loc = $allPlace;
                } elseif ($loc !== '' && !in_array($loc, places(), true)) {
                    continue; // okänd plats: låt flaskan vara
                }
                q('UPDATE vin_bottles SET location = ? WHERE id = ? AND wine_id = ?', [
                    $loc === '' ? null : $loc, $bottleId, $wineId,
                ]);
            }
            flash('Flaskorna är uppdaterade.');
            return '?p=wine&id=' . $wineId;
        }

        case 'save_wine': {
            $id = (int)($_POST['id'] ?? 0);
            $name = post_str('name');
            if ($name === null) {
                flash('Vinet måste ha ett namn.');
                return $id ? "?p=edit&id=$id" : '?p=edit';
            }
            $type = (string)($_POST['type'] ?? 'red');
            $f = [
                'name'          => $name,
                'producer'      => post_str('producer'),
                'vintage'       => post_year('vintage'),
                'type'          => isset(TYPES[$type]) ? $type : 'red',
                'varietal'      => post_str('varietal', 120),
                'country'       => post_str('country', 80),
                'region'        => post_str('region', 120),
                'appellation'   => post_str('appellation', 160),
                'begin_consume' => post_year('begin_consume'),
                'end_consume'   => post_year('end_consume'),
                'price_paid'    => post_money('price_paid'),
                'est_value'     => post_money('est_value'),
                'notes'         => post_str('notes', 4000),
            ];
            if ($id) {
                $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($f)));
                q("UPDATE vin_wines SET $set WHERE id = ?", [...array_values($f), $id]);
                flash('Vinet är sparat.');
            } else {
                $cols = implode(', ', array_keys($f));
                $marks = implode(', ', array_fill(0, count($f), '?'));
                q("INSERT INTO vin_wines ($cols) VALUES ($marks)", array_values($f));
                $id = (int)db()->lastInsertId();
                add_bottles($id, max(1, min(60, (int)($_POST['count'] ?? 1))), post_place('location'));
                if (!empty($_POST['scanned'])) {
                    q("UPDATE vin_wines SET window_source = 'AI' WHERE id = ?", [$id]);
                }
                $msg = 'Vinet är tillagt.';
                if (ai_enabled()) { // nya viner får en profil direkt
                    try {
                        ai_enrich(q('SELECT * FROM vin_wines WHERE id = ?', [$id])->fetchAll());
                    } catch (AiException $e) {
                        $msg .= ' Profilen kunde inte hämtas nu, prova knappen längre ned.';
                    }
                }
                flash($msg);
            }
            return '?p=wine&id=' . $id;
        }

        case 'scan': {
            try {
                $_SESSION['scan_draft'] = ai_scan_label((string)($_POST['image'] ?? ''));
            } catch (AiException $e) {
                flash($e->getMessage());
            }
            return '?p=edit';
        }

        case 'pair': {
            $dish = post_str('dish', 500);
            if ($dish === null) {
                return '?p=pair';
            }
            try {
                return '?p=pair&id=' . ai_pair($dish);
            } catch (AiException $e) {
                $_SESSION['pair_draft'] = $dish;
                flash($e->getMessage());
                return '?p=pair';
            }
        }

        case 'enrich': {
            $wineId = (int)($_POST['wine_id'] ?? 0);
            $w = q('SELECT * FROM vin_wines WHERE id = ?', [$wineId])->fetch();
            if (!$w) {
                return '?';
            }
            try {
                ai_enrich([$w]);
                flash('Vinprofilen är uppdaterad.');
            } catch (AiException $e) {
                flash($e->getMessage());
            }
            return '?p=wine&id=' . $wineId;
        }

        case 'place_add': {
            $name = post_str('name', 100);
            if ($name === null) {
                return '?p=places';
            }
            if (q('SELECT 1 FROM vin_places WHERE name = ?', [$name])->fetch()) {
                flash("Platsen $name finns redan.");
            } else {
                q('INSERT INTO vin_places (name) VALUES (?)', [$name]);
                flash("Platsen $name är tillagd.");
            }
            return '?p=places';
        }

        case 'place_rename': {
            $old = q('SELECT id, name FROM vin_places WHERE id = ?', [(int)($_POST['id'] ?? 0)])->fetch();
            $name = post_str('name', 100);
            if (!$old || $name === null || $name === $old['name']) {
                return '?p=places';
            }
            $other = q('SELECT id FROM vin_places WHERE name = ? AND id <> ?', [$name, $old['id']])->fetch();
            q('UPDATE vin_bottles SET location = ? WHERE location = ?', [$name, $old['name']]);
            if ($other) { // namnet finns redan: slå ihop platserna
                q('DELETE FROM vin_places WHERE id = ?', [$old['id']]);
                flash("{$old['name']} är sammanslagen med $name.");
            } else {
                q('UPDATE vin_places SET name = ? WHERE id = ?', [$name, $old['id']]);
                flash("{$old['name']} heter nu $name.");
            }
            return '?p=places';
        }

        case 'place_delete': {
            $old = q('SELECT id, name FROM vin_places WHERE id = ?', [(int)($_POST['id'] ?? 0)])->fetch();
            if ($old) {
                q('UPDATE vin_bottles SET location = NULL WHERE location = ?', [$old['name']]);
                q('DELETE FROM vin_places WHERE id = ?', [$old['id']]);
                flash("Platsen {$old['name']} är borttagen. Flaskorna där står nu utan plats.");
            }
            return '?p=places';
        }

        case 'place_move': {
            $to = post_place('to');
            $from = trim((string)($_POST['from'] ?? ''));
            if ($to === null) {
                flash('Välj vilken plats flaskorna ska flyttas till.');
                return '?p=places';
            }
            $n = $from === ''
                ? q("UPDATE vin_bottles SET location = ? WHERE consumed_on IS NULL AND (location IS NULL OR location = '')", [$to])->rowCount()
                : q('UPDATE vin_bottles SET location = ? WHERE consumed_on IS NULL AND location = ? AND location <> ?', [$to, $from, $to])->rowCount();
            flash($n === 1 ? "En flaska flyttad till $to." : "$n flaskor flyttade till $to.");
            return '?p=places';
        }

        case 'buy': {
            $req = [
                'kind'    => ($_POST['kind'] ?? '') === 'dinner' ? 'dinner' : 'store',
                'text'    => post_str('text', 500),
                'max_kr'  => max(0, min(100000, (int)($_POST['max_kr'] ?? 0))),
                'guests'  => max(0, min(100, (int)($_POST['guests'] ?? 0))),
                'horizon' => in_array($_POST['horizon'] ?? '', ['1-3', '3-5', '5-10'], true) ? $_POST['horizon'] : 'mixed',
            ];
            if ($req['kind'] === 'dinner' && $req['text'] === null) {
                flash('Beskriv vad som ska serveras.');
                return '?p=buy';
            }
            try {
                return '?p=buy&id=' . ai_buy($req);
            } catch (AiException $e) {
                $_SESSION['buy_draft'] = $req;
                flash($e->getMessage());
                return '?p=buy';
            }
        }

        case 'delete_wine': {
            q('DELETE FROM vin_wines WHERE id = ?', [(int)($_POST['id'] ?? 0)]);
            flash('Vinet är borttaget.');
            return '?';
        }
    }
    return '?';
}

function add_bottles(int $wineId, int $n, ?string $location): void
{
    $st = db()->prepare('INSERT INTO vin_bottles (wine_id, location, added_on) VALUES (?, ?, CURDATE())');
    for ($i = 0; $i < $n; $i++) {
        $st->execute([$wineId, $location]);
    }
}
