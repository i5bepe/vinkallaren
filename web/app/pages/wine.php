<?php
$id = (int)($_GET['id'] ?? 0);
$w = q('SELECT * FROM vin_wines WHERE id = ?', [$id])->fetch();
if (!$w) {
    http_response_code(404);
    page_header('Hittades inte');
    echo '<p class="empty">Vinet finns inte. <a href="?">Till källaren</a></p>';
    page_footer();
    return;
}
$all = q('SELECT * FROM vin_bottles WHERE wine_id = ? ORDER BY consumed_on IS NULL DESC, consumed_on DESC, id', [$id])->fetchAll();
$inCellar = array_values(array_filter($all, fn($b) => $b['consumed_on'] === null));
$drunk = array_values(array_filter($all, fn($b) => $b['consumed_on'] !== null));

$begin = $w['begin_consume'] !== null ? (int)$w['begin_consume'] : null;
$end = $w['end_consume'] !== null ? (int)$w['end_consume'] : null;
[$st, $stLabel] = window_status($begin, $end);

// En flaska per plats att välja på när man dricker.
$byLocation = [];
foreach ($inCellar as $b) {
    $byLocation[$b['location'] ?? ''] ??= ['id' => $b['id'], 'n' => 0];
    $byLocation[$b['location'] ?? '']['n']++;
}

$ai = wine_profile($id);
$facts = [
    'Typ'        => type_label($w['type']),
    'Producent'  => $w['producer'],
    'Druva'      => $ai['grapes'] ?? $w['varietal'],
    'Land'       => $w['country'],
    'Region'     => implode(', ', array_filter([$w['region'], $w['subregion']])),
    'Appellation'=> $w['appellation'],
    'Beteckning' => $w['designation'],
    'Vingård'    => $w['vineyard'],
    'Storlek'    => $w['size'] !== '750ml' ? $w['size'] : null,
    'Betalt'     => $w['price_paid'] !== null ? kr($w['price_paid']) . ' per flaska' : null,
    'Uppskattat värde' => $w['est_value'] !== null ? kr($w['est_value']) . ' per flaska' : null,
    'Betyg (CellarTracker)' => $w['community_score'] !== null ? str_replace('.', ',', (string)(float)$w['community_score']) . ' / 100' : null,
];

page_header($w['name'], 'cellar');
?>
<p class="back"><a href="?">‹ Källaren</a></p>
<article class="card">
  <div class="title">
    <span class="dot big t-<?= e($w['type']) ?>"></span>
    <h1><?= e($w['name']) ?> <span class="w-vintage"><?= e(vintage_label($w['vintage'] !== null ? (int)$w['vintage'] : null)) ?></span></h1>
  </div>

  <div class="keyfacts">
    <div><span class="k">I källaren</span><span class="v"><?= count($inCellar) ?> fl</span></div>
    <div><span class="k">Drickfönster</span><span class="v"><?= e(window_text($begin, $end)) ?></span>
      <?php if ($stLabel): ?><span class="badge s-<?= $st ?>"><?= e($stLabel) ?></span><?php endif; ?></div>
  </div>

  <dl class="facts">
    <?php foreach ($facts as $k => $v): if ($v === null || $v === '') continue; ?>
      <dt><?= e($k) ?></dt><dd><?= e($v) ?></dd>
    <?php endforeach; ?>
  </dl>
  <?php if ($w['notes']): ?><p class="notes"><?= nl2br(e($w['notes'])) ?></p><?php endif; ?>
  <p><a class="button" href="?p=edit&amp;id=<?= $id ?>">Ändra uppgifter</a></p>
</article>

<section class="card">
  <h2>Vinprofil</h2>
  <?php if ($ai): ?>
    <p><?= e($ai['style'] ?? '') ?></p>
    <div class="meters">
      <?php foreach (['body' => 'Fyllighet', 'tannin' => 'Strävhet', 'acidity' => 'Syra', 'sweetness' => 'Sötma'] as $k => $label):
          $n = max(1, min(5, (int)($ai[$k] ?? 1))); ?>
        <span class="m-label"><?= $label ?></span>
        <span class="meter" role="img" aria-label="<?= $n ?> av 5"><?php for ($i = 1; $i <= 5; $i++): ?><i<?= $i <= $n ? ' class="on"' : '' ?>></i><?php endfor; ?></span>
      <?php endforeach; ?>
    </div>
    <dl class="facts">
      <dt>Servera</dt><dd><?= e($ai['serve_temp'] ?? '') ?></dd>
      <dt>Luftning</dt><dd><?= e($ai['decant'] ?? '') ?></dd>
    </dl>
    <?php if (!empty($ai['pairings'])): ?>
      <h3>Passar till</h3>
      <ul class="tags"><?php foreach ($ai['pairings'] as $dish): ?><li><?= e($dish) ?></li><?php endforeach; ?></ul>
    <?php endif; ?>
    <p class="hint">AI-genererad profil<?= ($ai['confidence'] ?? '') === 'low' ? ', byggd på druva och ursprung snarare än kännedom om just det här vinet' : '' ?>.</p>
  <?php else: ?>
    <p class="hint">Vinet har ingen profil än.</p>
  <?php endif; ?>
  <?php if (ai_enabled()): ?>
  <form method="post" data-busy="Hämtar profil …">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="enrich">
    <input type="hidden" name="wine_id" value="<?= $id ?>">
    <button><?= $ai ? 'Gör om profilen' : 'Hämta profil med AI' ?></button>
  </form>
  <?php endif; ?>
</section>

<?php if ($inCellar): ?>
<details class="card" open>
  <summary>Drack en flaska</summary>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="drink">
    <?php if (count($byLocation) > 1): ?>
      <label>Från plats
        <select name="bottle_id">
          <?php foreach ($byLocation as $loc => $info): ?>
            <option value="<?= (int)$info['id'] ?>"><?= e($loc === '' ? 'Ingen plats angiven' : $loc) ?> (<?= $info['n'] ?> fl)</option>
          <?php endforeach; ?>
        </select>
      </label>
    <?php else: ?>
      <input type="hidden" name="bottle_id" value="<?= (int)$inCellar[0]['id'] ?>">
    <?php endif; ?>
    <label>Datum <input type="date" name="date" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></label>
    <fieldset class="rating">
      <legend>Betyg (valfritt)</legend>
      <?php for ($i = 1; $i <= 5; $i++): ?>
        <label><input type="radio" name="rating" value="<?= $i ?>"><span><?= $i ?> ★</span></label>
      <?php endfor; ?>
    </fieldset>
    <label>Anteckning (valfritt)
      <textarea name="note" rows="2" placeholder="Till vad, med vilka, hur smakade det?"></textarea>
    </label>
    <button class="primary">Spara som drucken</button>
  </form>
</details>
<?php endif; ?>

<details class="card"<?= $inCellar ? '' : ' open' ?>>
  <summary>Flaskor och platser</summary>
  <?php if (!places()): ?>
    <p class="hint">Lägg först upp dina platser, t.ex. ”Ställ 1” eller ”Låda 2”, under <a href="?p=places">Platser</a>. Sedan väljer du plats här.</p>
  <?php endif; ?>
  <?php if ($inCellar): ?>
  <form method="post" class="form" id="bottles-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="bottles">
    <input type="hidden" name="wine_id" value="<?= $id ?>">
    <?php if (places() && count($inCellar) > 1): ?>
      <label>Alla flaskor
        <?php place_select('all', null, 'Välj per flaska nedan'); ?>
      </label>
    <?php endif; ?>
    <?php foreach ($inCellar as $n => $b): ?>
      <div class="bottle-row">
        <label>Flaska <?= $n + 1 ?>
          <?php place_select('loc[' . (int)$b['id'] . ']', $b['location']); ?>
        </label>
        <label class="check"><input type="checkbox" name="remove[]" value="<?= (int)$b['id'] ?>"> Ta bort</label>
      </div>
    <?php endforeach; ?>
    <button>Spara</button>
  </form>
  <?php endif; ?>
  <form method="post" class="form inline">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add_bottles">
    <input type="hidden" name="wine_id" value="<?= $id ?>">
    <label>Antal <input type="number" name="count" value="1" min="1" max="60" inputmode="numeric"></label>
    <label>Plats <?php place_select('location', $inCellar ? $inCellar[0]['location'] : default_place()); ?></label>
    <button>Lägg till flaskor</button>
  </form>
  <p class="hint"><a href="?p=places">Hantera platser</a></p>
</details>

<?php if ($drunk): ?>
<section class="card">
  <h2>Druckna flaskor</h2>
  <ul class="log">
    <?php foreach ($drunk as $b): ?>
      <li><strong><?= e(sv_date($b['consumed_on'])) ?></strong> <?= stars($b['rating'] !== null ? (int)$b['rating'] : null) ?>
        <?php if ($b['note']): ?><br><?= nl2br(e($b['note'])) ?><?php endif; ?></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>
<script>
// "Alla flaskor" ställer om varje flaskas val direkt, så att man ser vad som sparas.
(function () {
  const all = document.querySelector('#bottles-form select[name=all]');
  if (!all) return;
  const each = document.querySelectorAll('#bottles-form .bottle-row select');
  all.addEventListener('change', () => {
    if (all.value !== '__keep') each.forEach(s => { s.value = all.value; });
  });
  each.forEach(s => s.addEventListener('change', () => { all.value = '__keep'; }));
})();
document.querySelectorAll('form[data-busy]').forEach(f => f.addEventListener('submit', () => {
  const b = f.querySelector('button'); b.disabled = true; b.textContent = f.dataset.busy;
}));
</script>
<?php page_footer(); ?>
