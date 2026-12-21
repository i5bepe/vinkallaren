<?php
declare(strict_types=1);

function page_header(string $title, string $active = ''): void
{
    $nav = [
        'cellar'  => ['Källare',     '?'],
        'pair'    => ['Middag',      '?p=pair'],
        'buy'     => ['Köp',         '?p=buy'],
        'soon'    => ['Drick snart', '?p=soon'],
        'history' => ['Historik',    '?p=history'],
        'edit'    => ['Lägg till',   '?p=edit'],
    ];
    $v = (string)@filemtime(__DIR__ . '/../assets/style.css');
    ?>
<!doctype html>
<html lang="sv">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#6d1a36">
<link rel="manifest" href="manifest.webmanifest">
<link rel="icon" href="assets/icon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="assets/icon-180.png">
<meta name="apple-mobile-web-app-title" content="Vinkällaren">
<title><?= e($title) ?> · Vinkällaren</title>
<link rel="stylesheet" href="assets/style.css?v=<?= e($v) ?>">
</head>
<body>
<header class="top">
  <a class="brand" href="?">Vinkällaren</a>
  <?php if ($active !== 'login'): ?>
  <nav class="tabs" aria-label="Huvudmeny">
    <?php foreach ($nav as $key => [$label, $href]): ?>
      <a href="<?= $href ?>"<?= $key === $active ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>
</header>
<main>
<?php if ($msg = take_flash()): ?>
  <p class="flash" role="status"><?= e($msg) ?></p>
<?php endif;
}

function page_footer(): void
{
    ?>
</main>
<?php if (is_logged_in()): ?>
<footer class="foot">
  <a href="?p=places">Platser</a>
  <?php if (login_required() && !empty($_SESSION['auth'])): ?>
  <form method="post" action="?p=logout"><?= csrf_field() ?><button class="link">Logga ut</button></form>
  <?php endif; ?>
</footer>
<?php endif; ?>
</body>
</html>
<?php
}

/** En vinrad i listor. $w behöver vinfält + qty. */
function wine_row(array $w, string $extra = ''): void
{
    [$st, $stLabel] = window_status(
        $w['begin_consume'] !== null ? (int)$w['begin_consume'] : null,
        $w['end_consume'] !== null ? (int)$w['end_consume'] : null
    );
    $place = array_filter([$w['appellation'] ?? $w['region'], $w['country']]);
    $price = $w['price_paid'] ?? $w['est_value'];
    $ai = !empty($w['profile']) ? (json_decode($w['profile'], true) ?: []) : [];
    $sub = array_filter([implode(', ', array_unique($place)), $ai['grapes'] ?? $w['varietal']]);
    $search = mb_strtolower(implode(' ', array_filter([
        $w['name'], $w['producer'], $w['varietal'], $w['country'], $w['region'],
        $w['appellation'], $w['vintage'], type_label($w['type']), $w['locations'] ?? '',
        $ai['grapes'] ?? '', implode(' ', $ai['pairings'] ?? []),
    ])));
    ?>
  <a class="wine" href="?p=wine&amp;id=<?= (int)$w['id'] ?>"
     data-type="<?= e($w['type']) ?>" data-country="<?= e($w['country']) ?>" data-status="<?= $st ?>"
     data-name="<?= e(mb_strtolower($w['name'])) ?>" data-vintage="<?= (int)$w['vintage'] ?>"
     data-value="<?= $price !== null ? (float)$price : '' ?>" data-end="<?= (int)($w['end_consume'] ?? 9999) ?>"
     data-qty="<?= (int)$w['qty'] ?>" data-search="<?= e($search) ?>">
    <span class="dot t-<?= e($w['type']) ?>" title="<?= e(type_label($w['type'])) ?>"></span>
    <span class="w-main">
      <span class="w-name"><?= e($w['name']) ?> <span class="w-vintage"><?= e(vintage_label($w['vintage'] !== null ? (int)$w['vintage'] : null)) ?></span></span>
      <span class="w-sub"><?= e(implode(' · ', $sub)) ?></span>
      <?php if ($extra !== ''): ?><span class="w-sub"><?= $extra ?></span><?php endif; ?>
    </span>
    <span class="w-side">
      <span class="qty"><?= (int)$w['qty'] ?>&nbsp;fl</span>
      <?php if ($price !== null): ?><span class="price" title="<?= $w['price_paid'] !== null ? 'Betalt per flaska' : 'Uppskattat värde per flaska' ?>"><?= kr($price) ?></span><?php endif; ?>
      <?php if ($stLabel): ?><span class="badge s-<?= $st ?>"><?= e($stLabel) ?></span><?php endif; ?>
    </span>
  </a>
<?php
}

/**
 * Rullista med platserna. Med $keep finns ett första val som betyder "ändra inte".
 * En plats som står på flaskan men inte längre finns i listan visas ändå, så att inget tappas tyst.
 */
function place_select(string $name, ?string $current, ?string $keep = null): void
{
    $current = (string)$current;
    $opts = places();
    if ($current !== '' && !in_array($current, $opts, true)) {
        $opts[] = $current;
    }
    echo '<select name="' . e($name) . '">';
    if ($keep !== null) {
        echo '<option value="__keep">' . e($keep) . '</option>';
    }
    echo '<option value="">Ingen plats</option>';
    foreach ($opts as $o) {
        echo '<option value="' . e($o) . '"' . ($keep === null && $o === $current ? ' selected' : '') . '>' . e($o) . '</option>';
    }
    echo '</select>';
}
