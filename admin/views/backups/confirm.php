<?php
$h = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$restore = $action === 'restore';
ob_start();
?>
<div class="page-header"><h1><?= $h($pageTitle) ?></h1></div>
<form class="card" method="post" action="/admin/backups/<?= $restore ? 'restore' : 'delete' ?>">
    <input type="hidden" name="_csrf" value="<?= $h($_csrfToken) ?>">
    <input type="hidden" name="file" value="<?= $h($name) ?>">
    <p><strong><?= $h($name) ?></strong></p>
    <?php if ($restore): ?>
        <p>Archiv z <?= $h($manifest['created_at']) ?>, verze CMS <?= $h($manifest['system_version']) ?>.</p>
        <p>Obnova nahradí obsah a soubory současného webu. CMS nejdřív vytvoří zálohu současného stavu, poté web obnoví a znovu publikuje. Stávající účty a hesla zůstanou v platnosti.</p>
    <?php else: ?>
        <p>Soubor bude trvale odstraněn z archivu.</p>
    <?php endif; ?>
    <div class="form-group">
        <label><input type="checkbox" name="confirmed" value="1" required>
            <?= $restore ? 'Potvrzuji obnovu současného webu z vybraného ZIPu.' : 'Potvrzuji smazání vybraného ZIPu.' ?>
        </label>
    </div>
    <button class="btn btn-danger" type="submit"><?= $restore ? 'Obnovit web' : 'Smazat zálohu' ?></button>
    <a class="btn btn-secondary" href="/admin/backups">Zrušit</a>
</form>
<?php $slot = ob_get_clean(); require __DIR__ . '/../layouts/main.php'; ?>
