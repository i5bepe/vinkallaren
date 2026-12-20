<?php
$y = (int)date('Y');
$wines = q("
    SELECT w.*, a.profile, COUNT(b.id) AS qty
    FROM vin_wines w
    JOIN vin_bottles b ON b.wine_id = w.id AND b.consumed_on IS NULL
    LEFT JOIN vin_wine_ai a ON a.wine_id = w.id
    WHERE w.end_consume IS NOT NULL AND w.end_consume <= ?
    GROUP BY w.id
    ORDER BY w.end_consume, w.name
", [$y + 1])->fetchAll();

$groups = [
    'Passerat drickfönstret' => array_filter($wines, fn($w) => $w['end_consume'] < $y),
    "Sista året ($y)"        => array_filter($wines, fn($w) => (int)$w['end_consume'] === $y),
    'Nästa år (' . ($y + 1) . ')' => array_filter($wines, fn($w) => (int)$w['end_consume'] === $y + 1),
];

page_header('Drick snart', 'soon');
?>
<h1>Drick snart</h1>
<p class="lead">Viner vars drickfönster har passerat eller tar slut inom kort. Fönstren är uppskattningar, ett vin blir inte dåligt vid årsskiftet.</p>

<?php if (!$wines): ?>
  <p class="empty">Inget brådskar just nu.</p>
<?php endif; ?>

<?php foreach ($groups as $title => $rows): if (!$rows) continue; ?>
  <h2><?= e($title) ?> <small><?= array_sum(array_column($rows, 'qty')) ?> fl</small></h2>
  <div class="list">
    <?php foreach ($rows as $w) wine_row($w, 'Fönster ' . e(window_text((int)$w['begin_consume'] ?: null, (int)$w['end_consume']))); ?>
  </div>
<?php endforeach; ?>
<?php page_footer(); ?>
