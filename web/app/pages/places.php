<?php
$rows = q("
    SELECT p.id, p.name,
           (SELECT COUNT(*) FROM vin_bottles b WHERE b.location = p.name AND b.consumed_on IS NULL) AS n
    FROM vin_places p ORDER BY p.name")->fetchAll();
$unplaced = (int)q("SELECT COUNT(*) FROM vin_bottles WHERE consumed_on IS NULL AND (location IS NULL OR location = '')")->fetchColumn();

page_header('Platser');
?>
<p class="back"><a href="?">‹ Källaren</a></p>
<h1>Platser</h1>
<p class="lead">Lägg upp ställ, hyllor och lådor här. Sedan väljer du plats i en lista för varje flaska.</p>

<form method="post" class="card form inline-add">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="place_add">
  <label>Ny plats <input type="text" name="name" maxlength="100" required placeholder="T.ex. Ställ 1"></label>
  <button class="primary">Lägg till</button>
</form>

<?php if ($rows): ?>
<section class="card">
  <h2>Dina platser</h2>
  <?php foreach ($rows as $r): ?>
    <div class="place-row">
      <form method="post" class="place-name">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="place_rename">
        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <input type="text" name="name" value="<?= e($r['name']) ?>" maxlength="100" required aria-label="Namn på platsen">
        <button>Byt namn</button>
      </form>
      <span class="qty"><?= (int)$r['n'] ?>&nbsp;fl</span>
      <form method="post" onsubmit="return confirm('Ta bort platsen? Flaskorna blir kvar i källaren men står utan plats.');">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="place_delete">
        <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
        <button class="link">Ta bort</button>
      </form>
    </div>
  <?php endforeach; ?>
  <p class="hint">Byter du namn till en plats som redan finns slås de två ihop.</p>
</section>

<form method="post" class="card form">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="place_move">
  <h2>Flytta många flaskor på en gång</h2>
  <?php if ($unplaced): ?>
    <p class="hint"><?= $unplaced === 1 ? 'En flaska saknar' : "$unplaced flaskor saknar" ?> plats.</p>
  <?php endif; ?>
  <div class="cols">
    <label>Från
      <select name="from">
        <option value="">Utan plats (<?= $unplaced ?> fl)</option>
        <?php foreach ($rows as $r): ?>
          <option value="<?= e($r['name']) ?>"><?= e($r['name']) ?> (<?= (int)$r['n'] ?> fl)</option>
        <?php endforeach; ?>
      </select>
    </label>
    <label>Till
      <select name="to" required>
        <?php if (count($rows) > 1): ?><option value="">Välj plats</option><?php endif; ?>
        <?php foreach ($rows as $r): ?>
          <option value="<?= e($r['name']) ?>"><?= e($r['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <button>Flytta flaskorna</button>
</form>
<?php endif; ?>
<?php page_footer(); ?>
