<?php
$wines = q("
    SELECT w.*, a.profile, COUNT(b.id) AS qty, GROUP_CONCAT(DISTINCT b.location SEPARATOR ' ') AS locations
    FROM vin_wines w
    JOIN vin_bottles b ON b.wine_id = w.id AND b.consumed_on IS NULL
    LEFT JOIN vin_wine_ai a ON a.wine_id = w.id
    GROUP BY w.id
    ORDER BY w.name, w.vintage
")->fetchAll();

$bottles = array_sum(array_column($wines, 'qty'));
$value = 0.0;
$types = $countries = [];
foreach ($wines as $w) {
    $value += (float)($w['price_paid'] ?? $w['est_value'] ?? 0) * $w['qty'];
    $types[$w['type']] = ($types[$w['type']] ?? 0) + $w['qty'];
    if ($w['country']) {
        $countries[$w['country']] = ($countries[$w['country']] ?? 0) + $w['qty'];
    }
}
arsort($types);
arsort($countries);

page_header('Källare', 'cellar');
?>
<p class="summary">
  <strong id="n-bottles"><?= $bottles ?></strong> flaskor ·
  <strong id="n-wines"><?= count($wines) ?></strong> viner ·
  ca <?= kr($value) ?>
</p>

<?php if (!$wines): ?>
  <p class="empty">Källaren är tom. <a href="?p=edit">Lägg till ett vin</a> eller kör importen.</p>
<?php else: ?>
<div class="filters">
  <input type="search" id="f-search" placeholder="Sök vin, druva, maträtt, plats …" aria-label="Sök">
  <div class="chips" role="group" aria-label="Filtrera på typ">
    <?php foreach ($types as $t => $n): ?>
      <button type="button" class="chip" data-filter="type" data-value="<?= e($t) ?>" aria-pressed="false">
        <span class="dot t-<?= e($t) ?>"></span><?= e(type_label($t)) ?> <small><?= $n ?></small>
      </button>
    <?php endforeach; ?>
    <button type="button" class="chip" data-filter="ready" data-value="1" aria-pressed="false">Drickfärdigt</button>
  </div>
  <div class="selects">
    <select id="f-country" aria-label="Land">
      <option value="">Alla länder</option>
      <?php foreach ($countries as $c => $n): ?>
        <option value="<?= e($c) ?>"><?= e($c) ?> (<?= $n ?>)</option>
      <?php endforeach; ?>
    </select>
    <select id="f-sort" aria-label="Sortering">
      <option value="name">Sortera: namn</option>
      <option value="end">Drick först</option>
      <option value="vintage">Årgång, äldst först</option>
      <option value="price-desc">Pris, högst först</option>
      <option value="price-asc">Pris, lägst först</option>
      <option value="qty">Antal flaskor</option>
    </select>
  </div>
</div>

<div class="list" id="list">
  <?php foreach ($wines as $w) wine_row($w); ?>
</div>
<p class="empty" id="no-hits" hidden>Inga viner matchar filtret.</p>
<script src="assets/app.js?v=<?= e((string)@filemtime(__DIR__ . '/../../assets/app.js')) ?>"></script>
<?php endif; ?>
<?php page_footer(); ?>
