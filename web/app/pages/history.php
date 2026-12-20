<?php
$rows = q("
    SELECT b.id AS bottle_id, b.consumed_on, b.rating, b.note, w.id, w.name, w.vintage, w.type
    FROM vin_bottles b
    JOIN vin_wines w ON w.id = b.wine_id
    WHERE b.consumed_on IS NOT NULL
    ORDER BY b.consumed_on DESC, b.id DESC
")->fetchAll();

page_header('Historik', 'history');
?>
<h1>Historik</h1>
<?php if (!$rows): ?>
  <p class="empty">Inga druckna flaskor än. Öppna ett vin och välj ”Drack en flaska”.</p>
<?php else: ?>
<p class="lead"><?= count($rows) ?> druckna flaskor.</p>
<div class="list">
  <?php foreach ($rows as $r): ?>
  <div class="wine static">
    <span class="dot t-<?= e($r['type']) ?>"></span>
    <span class="w-main">
      <a class="w-name" href="?p=wine&amp;id=<?= (int)$r['id'] ?>"><?= e($r['name']) ?>
        <span class="w-vintage"><?= e(vintage_label($r['vintage'] !== null ? (int)$r['vintage'] : null)) ?></span></a>
      <span class="w-sub"><?= e(sv_date($r['consumed_on'])) ?> <?= stars($r['rating'] !== null ? (int)$r['rating'] : null) ?></span>
      <?php if ($r['note']): ?><span class="w-note"><?= nl2br(e($r['note'])) ?></span><?php endif; ?>
    </span>
    <form method="post" class="w-side">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="undrink">
      <input type="hidden" name="bottle_id" value="<?= (int)$r['bottle_id'] ?>">
      <button class="link" title="Lägg tillbaka flaskan i källaren">Ångra</button>
    </form>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php page_footer(); ?>
