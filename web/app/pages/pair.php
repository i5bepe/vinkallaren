<?php
$id = (int)($_GET['id'] ?? 0);
$current = $id ? q('SELECT * FROM vin_pairings WHERE id = ?', [$id])->fetch() : null;
$recent = q('SELECT id, dish, created_at FROM vin_pairings ORDER BY id DESC LIMIT 8')->fetchAll();
$draft = $_SESSION['pair_draft'] ?? '';
unset($_SESSION['pair_draft']);

$examples = ['Grillad entrecôte med bearnaise', 'Svamprisotto', 'Fredagstacos', 'Ugnsbakad lax med citron', 'Ostbricka'];

page_header('Middag', 'pair');
?>
<h1>Vad blir det till middag?</h1>
<?php if (!ai_enabled()): ?>
  <p class="error">AI-funktionerna är avstängda. Lägg in <code>anthropic_key</code> i config.php.</p>
<?php else: ?>
<form method="post" class="card form" id="pair-form">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="pair">
  <label>Beskriv maten, så föreslår jag flaskor ur källaren
    <textarea name="dish" id="dish" rows="2" maxlength="500" required
      placeholder="T.ex. älgstek med gräddsås och rårörda lingon"><?= e($draft) ?></textarea>
  </label>
  <div class="chips">
    <?php foreach ($examples as $ex): ?>
      <button type="button" class="chip" data-example="<?= e($ex) ?>"><?= e($ex) ?></button>
    <?php endforeach; ?>
  </div>
  <button class="primary" id="pair-go">Föreslå vin</button>
  <p class="hint" id="pair-wait" hidden role="status">Letar i källaren … det tar ungefär tio sekunder.</p>
</form>
<script>
(function () {
  const form = document.getElementById('pair-form');
  const dish = document.getElementById('dish');
  form.querySelectorAll('[data-example]').forEach(b => b.addEventListener('click', () => {
    dish.value = b.dataset.example;
    dish.focus();
  }));
  form.addEventListener('submit', () => {
    document.getElementById('pair-go').disabled = true;
    document.getElementById('pair-wait').hidden = false;
  });
})();
</script>
<?php endif; ?>

<?php if ($current):
    $res = json_decode($current['result'], true) ?: ['summary' => '', 'picks' => []];
    $ids = array_column($res['picks'], 'wine_id');
    $wines = [];
    if ($ids) {
        $marks = implode(',', array_fill(0, count($ids), '?'));
        foreach (q("
            SELECT w.*, (SELECT a.profile FROM vin_wine_ai a WHERE a.wine_id = w.id) AS profile, (SELECT COUNT(*) FROM vin_bottles b WHERE b.wine_id = w.id AND b.consumed_on IS NULL) AS qty
            FROM vin_wines w WHERE w.id IN ($marks)", $ids)->fetchAll() as $w) {
            $wines[(int)$w['id']] = $w;
        }
    }
?>
<section class="result">
  <h2>Till ”<?= e($current['dish']) ?>”</h2>
  <?php if ($res['summary']): ?><p class="lead"><?= e($res['summary']) ?></p><?php endif; ?>
  <?php foreach ($res['picks'] as $n => $p): $w = $wines[$p['wine_id']] ?? null; if (!$w) continue; ?>
    <div class="pick">
      <div class="list"><?php wine_row($w); ?></div>
      <p><?= $n === 0 ? '<strong>Förstaval.</strong> ' : '' ?><?= e($p['reason']) ?></p>
      <?php if ($p['tip'] !== ''): ?><p class="hint"><?= e($p['tip']) ?></p><?php endif; ?>
      <?php if ((int)$w['qty'] === 0): ?><p class="hint">Den här flaskan är slut i källaren.</p><?php endif; ?>
    </div>
  <?php endforeach; ?>
  <p class="hint">Förslagen är AI-genererade utifrån vinernas typ, druva och ursprung.</p>
</section>
<?php endif; ?>

<?php if ($recent): ?>
<h2>Tidigare frågor</h2>
<ul class="log plain">
  <?php foreach ($recent as $r): ?>
    <li><a href="?p=pair&amp;id=<?= (int)$r['id'] ?>"><?= e(mb_strimwidth($r['dish'], 0, 80, '…')) ?></a>
      <small><?= e(sv_date(substr($r['created_at'], 0, 10))) ?></small></li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>
<?php page_footer(); ?>
