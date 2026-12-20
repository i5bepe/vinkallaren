<?php
$id = (int)($_GET['id'] ?? 0);
$w = $id ? q('SELECT * FROM vin_wines WHERE id = ?', [$id])->fetch() : null;
if ($id && !$w) {
    redirect('?');
}
// Utkast från en skannad etikett (bara för nytt vin). Visas en gång; formuläret bär sedan värdena.
$draft = null;
if (!$w && !empty($_SESSION['scan_draft'])) {
    $draft = $_SESSION['scan_draft'];
    unset($_SESSION['scan_draft']);
}
$src = $w ?: ($draft ?? []);
$val = fn(string $k) => e($src[$k] ?? '');
$money = fn(string $k) => isset($src[$k]) ? e(str_replace('.', ',', (string)(float)$src[$k])) : '';
$similar = [];
if ($draft && !empty($draft['producer'])) {
    $similar = q("
        SELECT w.id, w.name, w.vintage,
               (SELECT COUNT(*) FROM vin_bottles b WHERE b.wine_id = w.id AND b.consumed_on IS NULL) AS qty
        FROM vin_wines w WHERE w.producer = ? ORDER BY w.name, w.vintage LIMIT 8", [$draft['producer']])->fetchAll();
}
$countries = q("SELECT DISTINCT country FROM vin_wines WHERE country IS NOT NULL ORDER BY country")->fetchAll(PDO::FETCH_COLUMN);
$grapes = q("SELECT DISTINCT varietal FROM vin_wines WHERE varietal IS NOT NULL ORDER BY varietal")->fetchAll(PDO::FETCH_COLUMN);

page_header($w ? 'Ändra vin' : 'Lägg till vin', $w ? 'cellar' : 'edit');
?>
<?php if ($w): ?><p class="back"><a href="?p=wine&amp;id=<?= $id ?>">‹ Tillbaka till vinet</a></p><?php endif; ?>
<?php if (!$w && ai_enabled()): ?>
<form method="post" class="card form" id="scan-form">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="scan">
  <input type="hidden" name="image" id="scan-image">
  <h2>Skanna etiketten</h2>
  <p class="hint">Fota framsidan av flaskan, så fyller jag i formuläret nedan. Du kontrollerar innan något sparas.</p>
  <?php // Två knappar: på Android öppnar ett filfält utan capture bara bildväljaren, inte kameran. ?>
  <div class="cols">
    <label class="button filebutton">Ta foto
      <input type="file" class="scan-file" accept="image/*" capture="environment">
    </label>
    <label class="button filebutton">Välj bild
      <input type="file" class="scan-file" accept="image/*">
    </label>
  </div>
  <p class="hint" id="scan-status" hidden role="status"></p>
</form>
<?php endif; ?>

<?php if ($draft): ?>
<div class="card notice">
  <p><strong>Uppgifterna är avlästa från etiketten.</strong> Kontrollera dem, fyll i antal och plats och spara.
    Drickfönster och värde är uppskattningar.</p>
  <?php if (!empty($draft['comment'])): ?><p><?= e($draft['comment']) ?></p><?php endif; ?>
  <?php if ($similar): ?>
    <p>Från samma producent finns redan i källaren. Är det samma vin, öppna det och lägg till flaskor där:</p>
    <ul class="log plain">
      <?php foreach ($similar as $sw): ?>
        <li><a href="?p=wine&amp;id=<?= (int)$sw['id'] ?>"><?= e($sw['name']) ?> <?= e(vintage_label($sw['vintage'] !== null ? (int)$sw['vintage'] : null)) ?></a>
          <small><?= (int)$sw['qty'] ?> fl</small></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>
<?php endif; ?>

<form method="post" class="card form" data-busy="<?= !$w && ai_enabled() ? 'Sparar och hämtar vinprofil …' : '' ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="save_wine">
  <input type="hidden" name="scanned" value="<?= $draft ? 1 : '' ?>">
  <input type="hidden" name="id" value="<?= $id ?>">
  <h1><?= $w ? 'Ändra vin' : 'Lägg till vin' ?></h1>

  <label>Namn <input type="text" name="name" value="<?= $val('name') ?>" required maxlength="255" placeholder="Producent och vinets namn"></label>
  <label>Producent <input type="text" name="producer" value="<?= $val('producer') ?>" maxlength="255"></label>
  <div class="cols">
    <label>Årgång <input type="number" name="vintage" value="<?= $val('vintage') ?>" min="1800" max="2200" inputmode="numeric" placeholder="Tomt = NV"></label>
    <label>Typ
      <select name="type">
        <?php foreach (TYPES as $k => $label): ?>
          <option value="<?= $k ?>"<?= ($src['type'] ?? 'red') === $k ? ' selected' : '' ?>><?= e($label) ?></option>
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
  <div class="cols">
    <label>Betalt per flaska (kr) <input type="text" name="price_paid" value="<?= $money('price_paid') ?>" inputmode="decimal"></label>
    <label>Uppskattat värde (kr) <input type="text" name="est_value" value="<?= $money('est_value') ?>" inputmode="decimal"></label>
  </div>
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
<script>
(function () {
  // Visa att det händer något medan sidan väntar på AI-svaret.
  document.querySelectorAll('form[data-busy]').forEach(f => f.addEventListener('submit', () => {
    if (!f.dataset.busy) return;
    const b = f.querySelector('button.primary'); b.disabled = true; b.textContent = f.dataset.busy;
  }));

  const files = document.querySelectorAll('.scan-file');
  if (!files.length) return;
  const status = document.getElementById('scan-status');
  const say = t => { status.hidden = false; status.textContent = t; };

  // Krymp bilden i webbläsaren: snabbare uppladdning och fullt tillräckligt för att läsa en etikett.
  files.forEach(file => file.addEventListener('change', () => {
    const f = file.files[0];
    if (!f) return;
    say('Förbereder bilden …');
    const img = new Image();
    img.onload = () => {
      const scale = Math.min(1, 1568 / Math.max(img.naturalWidth, img.naturalHeight));
      const c = document.createElement('canvas');
      c.width = Math.round(img.naturalWidth * scale);
      c.height = Math.round(img.naturalHeight * scale);
      c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
      URL.revokeObjectURL(img.src);
      document.getElementById('scan-image').value = c.toDataURL('image/jpeg', 0.85);
      say('Läser etiketten … det tar ungefär tio sekunder.');
      files.forEach(x => { x.disabled = true; });
      document.getElementById('scan-form').submit();
    };
    img.onerror = () => say('Bilden gick inte att öppna. Prova en annan bild.');
    img.src = URL.createObjectURL(f);
  }));
})();
</script>
<?php page_footer(); ?>
