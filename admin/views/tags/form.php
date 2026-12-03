<?php
$pageTitle = 'Štítky';
$h = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
ob_start();
?>
<div class="page-header">
  <h1>Štítky · <?= $h($item['title']) ?></h1>
  <a class="btn btn-secondary" href="<?= $h($back) ?>">← Zpět</a>
</div>
<form class="card" method="POST" action="<?= $h($action) ?>">
  <input type="hidden" name="_csrf" value="<?= $h($_csrfToken) ?>">
  <div class="form-group">
    <label for="content-tags">Jeden štítek na řádek</label>
    <textarea id="content-tags" name="tags" rows="8" maxlength="8192" aria-describedby="content-tags-hint"><?= $h($tagsText) ?></textarea>
    <small id="content-tags-hint">Nejvýše 30 štítků po 60 znacích. Prázdný seznam odebere všechny štítky.</small>
  </div>
  <button class="btn btn-primary" type="submit">Uložit štítky</button>
</form>
<?php
$slot = ob_get_clean();
require __DIR__ . '/../layouts/main.php';
