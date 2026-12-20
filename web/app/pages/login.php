<?php page_header('Logga in', 'login'); ?>
<form method="post" class="card narrow">
  <?= csrf_field() ?>
  <h1>Logga in</h1>
  <?php if (!empty($error)): ?><p class="error"><?= e($error) ?></p><?php endif; ?>
  <label>Lösenord
    <input type="password" name="password" autocomplete="current-password" autofocus required>
  </label>
  <button class="primary">Logga in</button>
</form>
<?php page_footer(); ?>
