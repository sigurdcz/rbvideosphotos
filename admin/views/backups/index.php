<div class="page-header"><h1>Zálohy</h1></div>
<?php if ($archiveError !== null): ?>
    <div class="alert alert-error"><?= htmlspecialchars($archiveError) ?></div>
<?php else: ?>
    <form class="card" action="/admin/backups/upload" method="post" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?= htmlspecialchars($_csrfToken) ?>">
        <label for="archive">Nahrát ZIP zálohu</label>
        <input id="archive" name="archive" type="file" accept=".zip,application/zip" required>
        <button class="btn btn-primary" type="submit">Ověřit a uložit</button>
    </form>
    <?php if ($entries === []): ?>
        <p>V archivu zatím nejsou žádné zálohy.</p>
    <?php else: ?>
        <table class="table">
            <thead><tr><th>Archiv</th><th>Vytvořeno (UTC)</th><th>Verze CMS</th><th>Formát</th><th>Velikost</th><th>Stažení</th></tr></thead>
            <tbody>
            <?php foreach ($entries as $entry): ?>
                <tr>
                    <td><?= htmlspecialchars($entry['name']) ?></td>
                    <?php if (isset($entry['error'])): ?>
                        <td colspan="5"><?= htmlspecialchars($entry['error']) ?></td>
                    <?php else: ?>
                        <td><?= htmlspecialchars($entry['manifest']['created_at']) ?></td>
                        <td><?= htmlspecialchars($entry['manifest']['system_version']) ?></td>
                        <td><?= (int) $entry['manifest']['format_version'] ?></td>
                        <td><?= number_format($entry['bytes'] / 1048576, 2, ',', ' ') ?> MiB</td>
                        <td><a href="/admin/backups/download?file=<?= rawurlencode($entry['name']) ?>">Stáhnout ZIP</a></td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
    <p>Nahráním se ZIP uloží do archivu. Obnova používá samostatnou databázi a složku pro obnovené soubory.</p>
<?php endif; ?>
