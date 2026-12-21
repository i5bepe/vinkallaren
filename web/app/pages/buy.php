<?php
$id = (int)($_GET['id'] ?? 0);
$current = $id ? q('SELECT * FROM vin_buy WHERE id = ?', [$id])->fetch() : null;
$recent = q('SELECT id, kind, request, created_at FROM vin_buy ORDER BY id DESC LIMIT 8')->fetchAll();
$draft = $_SESSION['buy_draft'] ?? [];
unset($_SESSION['buy_draft']);
$kind = $draft['kind'] ?? ($current['kind'] ?? 'store');
$d = fn(string $k, string $for) => ($draft['kind'] ?? '') === $for && !empty($draft[$k]) ? e($draft[$k]) : '';

/** Kort rubrik för en sparad fråga. */
$title = function (array $row): string {
    $r = json_decode($row['request'], true) ?: [];
    if ($row['kind'] === 'dinner') {
        return 'Middag: ' . ($r['text'] ?? '');
    }
    $h = ['1-3' => '1–3 år', '3-5' => '3–5 år', '5-10' => '5–10 år', 'mixed' => '1–10 år'][$r['horizon'] ?? 'mixed'];
    return "Till källaren, $h" . (!empty($r['text']) ? ': ' . $r['text'] : '');
};

page_header('Köp', 'buy');
?>
<h1>Vad ska jag köpa?</h1>
<?php if (!ai_enabled()): ?>
  <p class="error">AI-funktionerna är avstängda. Lägg in <code>requesty_key</code> i config.php.</p>
<?php else: ?>
<details class="card"<?= $kind === 'store' ? ' open' : '' ?>>
  <summary>Till källaren, att lagra</summary>
  <form method="post" class="form buy-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="buy">
    <input type="hidden" name="kind" value="store">
    <p class="hint">Jag tittar på vad som redan finns i källaren och föreslår viner som fyller luckorna.</p>
    <div class="cols">
      <label>Ska lagras
        <select name="horizon">
          <?php foreach (['mixed' => 'Blandat, 1–10 år', '1-3' => '1–3 år', '3-5' => '3–5 år', '5-10' => '5–10 år'] as $k => $label): ?>
            <option value="<?= $k ?>"<?= ($draft['horizon'] ?? '') === $k ? ' selected' : '' ?>><?= $label ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Högst per flaska (kr) <input type="number" name="max_kr" value="<?= $d('max_kr', 'store') ?>" min="0" step="10" inputmode="numeric" placeholder="Valfritt"></label>
    </div>
    <label>Önskemål (valfritt)
      <textarea name="text" rows="2" maxlength="500" placeholder="T.ex. mer vitt, gärna Italien, något till julen 2030"><?= $d('text', 'store') ?></textarea>
    </label>
    <button class="primary">Föreslå viner att lagra</button>
    <p class="hint wait" hidden role="status">Går igenom källaren … det tar upp till en halv minut.</p>
  </form>
</details>

<details class="card"<?= $kind === 'dinner' ? ' open' : '' ?>>
  <summary>Till en planerad middag</summary>
  <form method="post" class="form buy-form">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="buy">
    <input type="hidden" name="kind" value="dinner">
    <label>Vad ska serveras?
      <textarea name="text" rows="3" maxlength="500" required placeholder="T.ex. förrätt: toast skagen, varmrätt: hjortytterfilé med svampsås, ostbricka"><?= $d('text', 'dinner') ?></textarea>
    </label>
    <div class="cols">
      <label>Antal gäster <input type="number" name="guests" value="<?= $d('guests', 'dinner') ?>" min="1" max="100" inputmode="numeric" placeholder="Valfritt"></label>
      <label>Högst per flaska (kr) <input type="number" name="max_kr" value="<?= $d('max_kr', 'dinner') ?>" min="0" step="10" inputmode="numeric" placeholder="Valfritt"></label>
    </div>
    <button class="primary">Föreslå viner till middagen</button>
    <p class="hint wait" hidden role="status">Tänker … det tar upp till en halv minut.</p>
    <p class="hint">Vill du välja bland flaskorna du redan har? Fråga under <a href="?p=pair">Middag</a>.</p>
  </form>
</details>
<script>
document.querySelectorAll('.buy-form').forEach(f => f.addEventListener('submit', () => {
  f.querySelector('button.primary').disabled = true;
  f.querySelector('.wait').hidden = false;
}));
</script>
<?php endif; ?>

<?php if ($current):
    $res = json_decode($current['result'], true) ?: ['summary' => '', 'suggestions' => []];
    $sb = fn(string $term) => 'https://www.systembolaget.se/sortiment/?q=' . rawurlencode($term);
?>
<section class="result">
  <h2><?= e($title($current)) ?></h2>
  <?php if ($res['summary']): ?><p class="lead"><?= e($res['summary']) ?></p><?php endif; ?>
  <?php foreach ($res['suggestions'] as $s): ?>
    <div class="card buy">
      <div class="title">
        <span class="dot t-<?= e($s['type']) ?>" title="<?= e(type_label($s['type'])) ?>"></span>
        <div class="w-main">
          <span class="w-name"><?= e($s['name']) ?></span>
          <span class="w-sub"><?= e(implode(' · ', array_filter([$s['origin'], $s['grapes']]))) ?></span>
        </div>
        <span class="w-side">
          <?php if ($s['price_sek'] > 0): ?><span class="qty">ca <?= kr($s['price_sek']) ?></span><?php endif; ?>
          <?php if ($s['bottles'] > 0): ?><span class="price"><?= (int)$s['bottles'] ?> fl</span><?php endif; ?>
        </span>
      </div>
      <p><?= e($s['why']) ?></p>
      <?php if ($s['when'] !== ''): ?><p class="hint"><?= e($s['when']) ?></p><?php endif; ?>
      <p class="buy-links">
        <a class="button" href="<?= e($sb($s['search'])) ?>" target="_blank" rel="noopener noreferrer">Sök på Systembolaget</a>
        <?php if ($s['alt_search'] !== '' && $s['alt_search'] !== $s['search']): ?>
          <a href="<?= e($sb($s['alt_search'])) ?>" target="_blank" rel="noopener noreferrer">Liknande: <?= e($s['alt_search']) ?></a>
        <?php endif; ?>
      </p>
    </div>
  <?php endforeach; ?>
  <p class="hint">Förslagen är AI-genererade och bygger inte på Systembolagets aktuella sortiment.
    Pris och tillgång är uppskattningar, så kontrollera med sökknappen. Finns inte just det vinet visar ”Liknande” samma stil.</p>
</section>
<?php endif; ?>

<?php if ($recent): ?>
<h2>Tidigare förslag</h2>
<ul class="log plain">
  <?php foreach ($recent as $r): ?>
    <li><a href="?p=buy&amp;id=<?= (int)$r['id'] ?>"><?= e(mb_strimwidth($title($r), 0, 80, '…')) ?></a>
      <small><?= e(sv_date(substr($r['created_at'], 0, 10))) ?></small></li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>
<?php page_footer(); ?>
