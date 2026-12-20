<?php
$id = (int)($_GET['id'] ?? 0);
$w = $id ? q('SELECT * FROM vin_wines WHERE id = ?', [$id])->fetch() : null;
if ($id && !$w) {
    redirect('?');
}
$val = fn(string $k) => e($w[$k] ?? '');
$countries = q("SELECT DISTINCT country FROM vin_wines WHERE country IS NOT NULL ORDER BY country")->fetchAll(PDO::FETCH_COLUMN);
$grapes = q("SELECT DISTINCT varietal FROM vin_wines WHERE varietal IS NOT NULL ORDER BY varietal")->fetchAll(PDO::FETCH_COLUMN);

page_header($w ? 'Ändra vin' : 'Lägg till vin', $w ? 'cellar' : 'edit');
?>
<?php if ($w): ?><p class="back"><a href="?p=wine&amp;id=<?= $id ?>">‹ Tillbaka till vinet</a></p><?php endif; ?>
<form method="post" class="card form">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save_wine">
  <input type="hidden" name="id" value="<?= $id ?>">
  <h1><?= $w ? 'Ändra vin' : 'Lägg till vin' ?></h1>

  <label>Namn <input type="text" name="name" value="<?= $val('name') ?>" required maxlength="255" placeholder="Producent och vinets namn"></label>
  <label>Producent <input type="text" name="producer" value="<?= $val('producer') ?>" maxlength="255"></label>
  <div class="cols">
    <label>Årgång <input type="number" name="vintage" value="<?= $val('vintage') ?>" min="1800" max="2200" inputmode="numeric" placeholder="Tomt = NV"></label>
    <label>Typ
      <select name="type">
        <?php foreach (TYPES as $k => $label): ?>
          <option value="<?= $k ?>"<?= ($w['type'] ?? 'red') === $k ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>
  <label>Druva <input type="text" name="varietal" value="<?= $val('varietal') ?>" list="grapes" maxlength="120"></label>
  <div class="cols">
    <label>Land <input type="text" name="country" value="<?= $val('country') ?>" list="countries" maxlength="80"></label>
    <label>Region <input type="text" name="region" value="<?= $val('region') ?>" maxlength="120"></label>
  </div>
  <label>Appellation <input type="text" name="appellation" value="<?= $val('appellation') ?>" maxlength="160"></label>
  <div class="cols">
    <label>Drick från (år) <input type="number" name="begin_consume" value="<?= $val('begin_consume') ?>" min="1800" max="2200" inputmode="numeric"></label>
    <label>Drick senast (år) <input type="number" name="end_consume" value="<?= $val('end_consume') ?>" min="1800" max="2200" inputmode="numeric"></label>
  </div>
  <label>Betalt per flaska (kr) <input type="text" name="price_paid" value="<?= $w && $w['price_paid'] !== null ? e(str_replace('.', ',', (string)(float)$w['price_paid'])) : '' ?>" inputmode="decimal"></label>
  <?php if (!$w): ?>
  <div class="cols">
    <label>Antal flaskor <input type="number" name="count" value="1" min="1" max="60" inputmode="numeric"></label>
    <label>Plats <input type="text" name="location" list="locations" maxlength="100" placeholder="Valfritt"></label>
  </div>
  <?php endif; ?>
  <label>Egna anteckningar <textarea name="notes" rows="3"><?= $val('notes') ?></textarea></label>
  <button class="primary"><?= $w ? 'Spara' : 'Lägg till' ?></button>

  <datalist id="countries"><?php foreach ($countries as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist>
  <datalist id="grapes"><?php foreach ($grapes as $g): ?><option value="<?= e($g) ?>"><?php endforeach; ?></datalist>
  <datalist id="locations"><?php foreach (known_locations() as $l): ?><option value="<?= e($l) ?>"><?php endforeach; ?></datalist>
</form>

<?php if ($w): ?>
<form method="post" class="card danger" onsubmit="return confirm('Ta bort vinet och alla dess flaskor, även historiken?');">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="delete_wine">
  <input type="hidden" name="id" value="<?= $id ?>">
  <button class="link">Ta bort vinet helt</button>
</form>
<?php endif; ?>
<?php page_footer(); ?>
