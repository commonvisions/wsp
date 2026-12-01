<?php
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$siteBase = trim($_SESSION['wspvars']['wspbasediradd'] ?? '', '/');
$mediaUrl = static fn(string $path): string =>
    '/' . implode('/', array_map('rawurlencode', explode('/', ltrim($siteBase . $path, '/'))));
$fileUrl = $mediaUrl($details['fullpath']);
$editUrl = 'mediadetails.php?' . http_build_query([
    'showfile' => $details['fullpath'],
    'medialoc' => 'filemanagement.php',
]);
$usage = [
    'Inhalte' => count($details['usage_content']),
    'Globale Inhalte' => count($details['usage_global']),
    'Men&uuml;' => count($details['usage_menu']),
    'Stylesheets' => count($details['usage_style']),
    'Module' => count($details['usage_modtable']),
];
?>
<div data-media-details>
    <?php if ($details['preview'] !== '' || $details['thumbnail'] !== ''): ?>
        <div class="row mb-3">
            <?php foreach (['preview' => 'Vorschau', 'thumbnail' => 'Vorschaubild'] as $key => $label): ?>
                <?php if ($details[$key] !== ''): ?>
                    <figure class="col mb-0 text-center">
                        <img class="img-fluid rounded border" style="max-height: 20rem; object-fit: contain"
                             src="<?= $escape($mediaUrl($details[$key])) ?>" alt="">
                        <figcaption class="small text-muted mt-1"><?= $escape($label) ?></figcaption>
                    </figure>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <dl class="row mb-3">
        <dt class="col-sm-3">Dateipfad</dt>
        <dd class="col-sm-9 text-break"><?= $escape($details['fullpath']) ?></dd>
        <dt class="col-sm-3">Dateigr&ouml;&szlig;e</dt>
        <dd class="col-sm-9"><?= number_format((int) $details['filesize'], 0, ',', '.') ?> B</dd>
        <?php if (!empty($details['fileinfo'][0]) && !empty($details['fileinfo'][1])): ?>
            <dt class="col-sm-3">Abmessungen</dt>
            <dd class="col-sm-9"><?= (int) $details['fileinfo'][0] ?> &times; <?= (int) $details['fileinfo'][1] ?> px</dd>
        <?php endif; ?>
        <?php if ($details['mediadesc'] !== ''): ?>
            <dt class="col-sm-3">Beschreibung</dt>
            <dd class="col-sm-9 text-break"><?= nl2br($escape($details['mediadesc'])) ?></dd>
        <?php endif; ?>
        <?php if ($details['mediakeys'] !== ''): ?>
            <dt class="col-sm-3">Schlagw&ouml;rter</dt>
            <dd class="col-sm-9 text-break"><?= $escape($details['mediakeys']) ?></dd>
        <?php endif; ?>
    </dl>

    <h6>Verwendung</h6>
    <?php if (array_sum($usage) > 0): ?>
        <ul class="list-group mb-3">
            <?php foreach (array_filter($usage) as $label => $count): ?>
                <li class="list-group-item d-flex justify-content-between align-items-center py-2">
                    <?= $label ?> <span class="badge badge-secondary badge-pill"><?= $count ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p class="text-muted">Keine Verwendungen gefunden.</p>
    <?php endif; ?>

    <div class="border-top pt-3">
        <a class="btn btn-primary" href="<?= $escape($fileUrl) ?>" target="_blank" rel="noopener">Datei &ouml;ffnen</a>
        <a class="btn btn-outline-secondary" href="<?= $escape($editUrl) ?>" target="_blank" rel="noopener">Datei bearbeiten</a>
    </div>
</div>
