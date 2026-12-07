<?php

declare(strict_types=1);

$appConfig = require __DIR__ . '/../config/app.php';
$url = static fn (string $path): string => $appConfig['base_path'] . '/' . ltrim($path, '/');
$fileName = isset($_GET['file-name']) && is_string($_GET['file-name'])
    ? trim($_GET['file-name'])
    : '';
$initialHtml = '<h2>Prototype story</h2><p>Paste external HTML, normalize it, and edit it.</p>';
$loadError = '';
$paragraphTemplates = [];
foreach (glob($appConfig['templates_dir'] . '/*.html') ?: [] as $templateFile) {
    $content = file_get_contents($templateFile);
    if ($content !== false) {
        $paragraphTemplates[basename($templateFile, '.html')] = $content;
    }
}

if ($fileName !== '') {
    require_once __DIR__ . '/../src/StoryRepository.php';
    require_once __DIR__ . '/../src/HtmlSanitizer.php';
    try {
        $initialHtml = HtmlSanitizer::clean(
            StoryRepository::load($fileName),
            $appConfig['legacy_uploads_urls']
        );
    } catch (InvalidArgumentException | RuntimeException $exception) {
        http_response_code(404);
        $loadError = $exception->getMessage();
        $fileName = '';
    }
}

?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <base href="<?= htmlspecialchars(rtrim($appConfig['base_path'], '/') . '/', ENT_QUOTES, 'UTF-8') ?>">
    <title>Story editor prototype</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($url('bootstrap.min.css?v=5'), ENT_QUOTES, 'UTF-8') ?>">
    <?php include __DIR__ . '/../templates/bcz-publish-styles.html'; ?>
    <link rel="stylesheet" href="<?= htmlspecialchars($url('prototype.css?v=10'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($url('paragrapheditor.css?v=1'), ENT_QUOTES, 'UTF-8') ?>">
    <link rel="stylesheet" href="<?= htmlspecialchars($url('editor.bundle.css?v=10'), ENT_QUOTES, 'UTF-8') ?>">
    <meta name="story-editor-base-path" content="<?= htmlspecialchars($appConfig['base_path'], ENT_QUOTES, 'UTF-8') ?>">
    <meta name="story-editor-uploads-url" content="<?= htmlspecialchars($appConfig['uploads_url'], ENT_QUOTES, 'UTF-8') ?>">
    <meta name="story-editor-legacy-uploads-urls" content="<?= htmlspecialchars(json_encode($appConfig['legacy_uploads_urls'], JSON_THROW_ON_ERROR), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body>
<div id="story-editor-app" class="story-editor-app">
<main class="editor-workspace py-4">
    <a class="btn btn-link px-0 mb-2" href="<?= htmlspecialchars($url('index.php'), ENT_QUOTES, 'UTF-8') ?>">&larr; Back to story repository</a>
    <h1>Story editor prototype</h1>
    <p class="text-muted">Paste external HTML, normalize it, edit it, and save server-approved HTML.</p>

    <div class="workspace-grid">
    <form id="editor-form" class="editor-column">
        <div class="mb-3">
            <label for="file-name">File Name</label>
            <input
                id="file-name"
                class="form-control"
                name="file-name"
                value="<?= htmlspecialchars($fileName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
                pattern="[A-Za-z0-9_\-]+"
                maxlength="100"
                aria-describedby="file-name-help"
            >
            <small id="file-name-help" class="form-text text-body-secondary">Without .html; leave empty to avoid saving a story file. Existing files are overwritten.</small>
        </div>
        <?php if ($loadError !== ''): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($loadError, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></div>
        <?php endif; ?>
        <div class="mb-3">
            <label for="fixture-select">Load paste fixture</label>
            <select id="fixture-select" class="form-control">
                <option value="">Choose a fixture...</option>
                <option value="google-docs.html">Google Docs-like HTML</option>
                <option value="word.html">Microsoft Word-like HTML</option>
                <option value="generic.html">Generic HTML</option>
            </select>
            <div class="mt-2">
                <label for="html-file">Import clipboard HTML file</label>
                <input id="html-file" class="form-control" type="file" accept=".html,.htm,text/html">
            </div>
            <div class="mt-2">
                <label for="google-doc-url">Import published or accessible Google Docs URL</label>
                <div class="google-doc-import-row">
                    <input id="google-doc-url" class="form-control" type="url" placeholder="https://docs.google.com/document/d/…">
                    <button id="google-doc-import" type="button" class="btn btn-outline-secondary">Import URL</button>
                </div>
            </div>
        </div>

        <div class="editor-controls">
        <div class="editor-command-grid" role="toolbar" aria-label="Story formatting">
            <div class="editor-command-row">
                <button type="button" class="btn btn-outline-secondary" data-command="heading2">H2</button>
                <button type="button" class="btn btn-outline-secondary" data-command="heading3">H3</button>
                <button type="button" class="btn btn-outline-secondary" data-command="toggleBold">Bold</button>
                <button type="button" class="btn btn-outline-secondary" data-command="toggleItalic">Italic</button>
                <button type="button" class="btn btn-outline-secondary" data-command="normalText">Normal</button>
                <button type="button" class="btn btn-outline-secondary" data-command="toggleBulletList">Bullets</button>
                <button type="button" class="btn btn-outline-secondary" data-command="toggleOrderedList">Numbers</button>
                <button type="button" class="btn btn-outline-secondary" data-command="setHorizontalRule">Rule</button>
            </div>
            <div class="editor-command-row">
                <button type="button" class="btn btn-outline-secondary" data-command="toggleBlockquote">Quote</button>
                <button type="button" class="btn btn-outline-secondary" data-command="link">Link</button>
                <button type="button" class="btn btn-outline-secondary" data-command="image">Image</button>
                <button type="button" class="btn btn-outline-secondary" data-command="insertTable">Table</button>
                <button type="button" class="btn btn-outline-secondary" data-command="youtube">YouTube</button>
                <button type="button" class="btn btn-outline-secondary" data-command="audio">Audio</button>
                <button id="history-undo" type="button" class="btn btn-outline-secondary ms-auto" title="Undo the last editor change">Undo</button>
            </div>
            <div class="editor-command-row">
                <select id="paragraph-style" class="form-select paragraph-style-select" aria-label="Paragraph style">
                    <option value="">Normal paragraph</option>
                    <option value="lead">Lead paragraph</option>
                    <option value="note">Note paragraph</option>
                    <option value="quote">Quote paragraph</option>
                    <option value="caption">Caption paragraph</option>
                </select>
                <select id="paragraph-template" class="form-select paragraph-template-select" aria-label="Paragraph template">
                    <option value="">Choose a template...</option>
                    <?php foreach ($paragraphTemplates as $name => $template): ?>
                        <option value="<?= htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                            <?= htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button id="insert-template" type="button" class="btn btn-sm btn-outline-secondary" title="Insert paragraph template">&gt;</button>
                <button type="button" class="btn btn-outline-secondary" data-command="cleanSpacing">Clean spacing</button>
                <button type="button" class="btn btn-outline-secondary" data-command="toggleHtml">HTML</button>
            </div>
            <div class="editor-command-row">
                <button id="find-replace-open" type="button" class="btn btn-outline-secondary">Find / Replace</button>
                <button id="toggle-invisibles" type="button" class="btn btn-outline-secondary">Invisibles</button>
                <button type="button" class="btn btn-outline-secondary" data-command="undoReload">Undo/Reload</button>
                <button class="btn btn-primary ms-auto" type="submit">Save sanitized HTML</button>
            </div>
        </div>
        </div>

        <div id="image-controls" class="image-controls alert alert-light border d-none">
            <label for="image-alt" class="me-2 mb-0">Alt text</label>
            <input id="image-alt" class="form-control image-alt-input me-2" maxlength="500">
            <button id="image-full-width" type="button" class="btn btn-sm btn-outline-secondary" title="Select an image, then use this button to make that image use the full article width.">Full width</button>
            <button id="image-caption" type="button" class="btn btn-sm btn-outline-secondary">Toggle caption</button>
            <button id="gallery-2" type="button" class="btn btn-sm btn-outline-secondary">Gallery 2</button>
            <button id="gallery-3" type="button" class="btn btn-sm btn-outline-secondary">Gallery 3</button>
            <button id="gallery-4" type="button" class="btn btn-sm btn-outline-secondary">Gallery 4</button>
            <button id="image-crop" type="button" class="btn btn-sm btn-outline-secondary">Crop</button>
            <button id="image-delete" type="button" class="btn btn-sm btn-outline-danger">Delete</button>
        </div>
        <div id="find-replace-dialog" class="find-replace-dialog d-none" role="dialog" aria-modal="true" aria-labelledby="find-replace-title">
            <div class="find-replace-dialog-content">
                <h2 id="find-replace-title" class="h4">Find and replace</h2>
                <label for="find-text">Find</label>
                <input id="find-text" class="form-control mb-2" autocomplete="off">
                <label for="replace-text">Replace with</label>
                <input id="replace-text" class="form-control mb-3" autocomplete="off">
                <div class="form-check mb-3">
                    <input id="find-case-sensitive" class="form-check-input" type="checkbox">
                    <label class="form-check-label" for="find-case-sensitive">Match case</label>
                </div>
                <div class="d-flex flex-wrap justify-content-end gap-2">
                    <button id="find-replace-cancel" type="button" class="btn btn-outline-secondary">Cancel</button>
                    <button id="find-next" type="button" class="btn btn-outline-secondary">Find next</button>
                    <button id="replace-current" type="button" class="btn btn-outline-secondary">Replace</button>
                    <button id="replace-all" type="button" class="btn btn-primary">Replace all</button>
                </div>
            </div>
        </div>

        <div id="table-controls" class="table-controls alert alert-light border d-none">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <label class="form-check-label">
                    <input id="table-borders" class="form-check-input me-1" type="checkbox" checked>
                    Borders
                </label>
                <label for="table-width">Width</label>
                <select id="table-width" class="form-select form-select-sm table-width-select">
                    <option value="full">100%</option>
                    <option value="auto">Content</option>
                </select>
                <div class="btn-group btn-group-sm" aria-label="Cell alignment">
                    <button type="button" class="btn btn-outline-secondary" data-cell-align="left">Left</button>
                    <button type="button" class="btn btn-outline-secondary" data-cell-align="center">Center</button>
                    <button type="button" class="btn btn-outline-secondary" data-cell-align="right">Right</button>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2 mt-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-table-command="addRowBefore">Row above</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-table-command="addRowAfter">Row below</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-table-command="deleteRow">Delete row</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-table-command="addColumnBefore">Column left</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-table-command="addColumnAfter">Column right</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-table-command="deleteColumn">Delete column</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-table-command="mergeCells">Merge cells</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-table-command="splitCell">Split cell</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-table-command="toggleHeaderRow">Header row</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-table-command="toggleHeaderColumn">Header column</button>
                <button type="button" class="btn btn-sm btn-outline-danger" data-table-command="deleteTable">Delete table</button>
            </div>
        </div>

        <div id="html-source-panel" class="html-source-dialog d-none" role="dialog" aria-modal="true" aria-labelledby="html-source-title">
            <div class="html-source-dialog-content">
                <h2 id="html-source-title" class="h4">Editable HTML</h2>
                <textarea id="html-source" class="form-control" wrap="soft" spellcheck="false"></textarea>
                <div class="mt-3 text-end">
                    <button id="html-cancel" type="button" class="btn btn-outline-secondary">Cancel</button>
                    <button id="html-apply" type="button" class="btn btn-primary">Apply HTML</button>
                </div>
            </div>
        </div>

        <div id="editor" class="story-editor border rounded"></div>
        <input id="image-file" type="file" accept="image/jpeg,image/png,image/webp,image/gif,image/svg+xml" hidden>
    </form>

    <section class="output-column" aria-label="Sanitized output">
        <div id="status" class="alert alert-secondary" role="status" aria-live="polite">Ready.</div>
        <div class="d-flex flex-wrap align-items-center justify-content-between mb-2">
            <h2 class="h4 mb-0">Rendered preview</h2>
            <div class="btn-group preview-width-controls" role="group" aria-label="Preview width">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-preview-width="375">375 px</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-preview-width="390">390 px</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" data-preview-width="430">430 px</button>
                <button type="button" class="btn btn-sm btn-outline-secondary active" data-preview-width="auto">Fit</button>
            </div>
        </div>
        <div class="preview-viewport">
            <div id="html-preview" class="border rounded bg-white p-3 preview-content"><?= $initialHtml ?></div>
        </div>
        <div id="preview-counts" class="preview-counts" aria-live="polite"></div>
        <details id="approved-html-details" class="approved-html-details mt-4">
            <summary class="h4">Server-approved HTML</summary>
            <pre id="clean-output" class="border rounded bg-light p-3"><?= htmlspecialchars($initialHtml, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></pre>
        </details>
    </section>
    </div>
</main>
</div>
<div id="crop-dialog" class="crop-dialog d-none" role="dialog" aria-modal="true" aria-labelledby="crop-title">
    <div class="crop-dialog-content">
        <h2 id="crop-title" class="h4">Crop image</h2>
        <div class="crop-image-container"><img id="crop-image" alt=""></div>
        <div class="mt-3 text-end">
            <button id="crop-cancel" type="button" class="btn btn-outline-secondary">Cancel</button>
            <button id="crop-save" type="button" class="btn btn-primary">Save cropped image</button>
        </div>
        <div id="leave-dialog" class="leave-dialog d-none" role="dialog" aria-modal="true" aria-labelledby="leave-dialog-title">
            <div class="leave-dialog-content">
                <h2 id="leave-dialog-title" class="h4">Unsaved changes</h2>
                <p>Save this story before leaving, discard the changes, or stay on this page.</p>
                <div class="d-flex flex-wrap justify-content-end gap-2">
                    <button id="leave-cancel" type="button" class="btn btn-outline-secondary">Cancel</button>
                    <button id="leave-discard" type="button" class="btn btn-outline-danger">Discard</button>
                    <button id="leave-save" type="button" class="btn btn-primary">Save and leave</button>
                </div>
            </div>
        </div>
    </div>
</div>
<template id="initial-content">
    <?= $initialHtml ?>
</template>
<script type="application/json" id="paragraph-templates">
    <?= json_encode($paragraphTemplates, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>
</script>
<script type="module" src="<?= htmlspecialchars($url('editor.bundle.js?v=10'), ENT_QUOTES, 'UTF-8') ?>"></script>
</body>
</html>
