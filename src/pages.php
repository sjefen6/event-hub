<?php
declare(strict_types=1);

// Swagger UI on swagger.io, showing openapi.json from GitHub.
const API_REFERENCE = 'https://petstore.swagger.io/?url=https://raw.githubusercontent.com/sjefen6/event-hub/main/openapi.json';

function nfcGuideUrl(): string
{
    return 'https://github.com/sjefen6/event-hub/blob/main/nfc/README' . (language() === 'nb' ? '.nb.md' : '.md');
}

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// The home page, or a page for one tag: scanned, as the 'edit' form or as its 'qr' code.
function showHome(?string $tag = null, ?string $view = null): never
{
    $title = $tag === null ? '' : t($view === 'qr' ? 'QR code' : 'Tag') . ' · ';
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!doctype html>
<html lang="<?= language() ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $title ?>Event Hub</title>
    <link rel="icon" href="/icon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="/app.css">
    <link rel="stylesheet" href="/tags.css">
    <script type="module" src="/tags.js"></script>
</head>
<body>
<main class="tags">
    <?php if ($tag === null): ?>
    <img src="/icon.svg" width="60" height="60" alt="">
    <h1>Event Hub</h1>
    <p><?= t('Record events with a webhook, a tap, an NFC tag or a QR code.') ?></p>
    <section id="manager" hidden>
        <div class="heading">
            <h2><?= t('My tags') ?></h2>
            <a href="/tag/<?= uuid() ?>"><?= t('+ New tag') ?></a>
        </div>
        <p id="empty"><?= t('Scan a tag or create a new tag link.') ?></p>
        <ul id="list"></ul>
        <div class="actions">
            <button id="export" hidden><?= t('Copy tags') ?></button>
            <button id="import" aria-controls="restore" aria-expanded="false"><?= t('Import') ?></button>
        </div>
        <form id="restore" hidden>
            <label for="backup"><?= t('Paste copied tags') ?></label>
            <textarea id="backup" rows="4" autocomplete="off" spellcheck="false" required></textarea>
            <button class="primary"><?= t('Import tags') ?></button>
        </form>
        <p id="notice" role="status"></p>
    </section>
    <nav class="links">
        <a href="https://github.com/sjefen6/event-hub"><?= t('View on GitHub') ?> <?php externalIcon() ?></a>
        <a href="<?= API_REFERENCE ?>"><?= t('API reference') ?> <?php externalIcon() ?></a>
    </nav>
    <template id="row">
        <li>
            <a class="edit"><strong></strong><small></small></a>
            <button class="address" title="<?= t('Copy tag link') ?>">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="8" width="13" height="13" rx="3"/><path d="M15 5a2 2 0 0 0-2-2H6a3 3 0 0 0-3 3v7a2 2 0 0 0 2 2"/></svg>
            </button>
            <a class="code" title="<?= t('Show QR code') ?>"><?php qrIcon() ?></a>
            <button class="delete"><?= t('Delete') ?></button>
        </li>
    </template>
    <?php else: ?>
    <a class="brand" href="/"><img src="/icon.svg" width="26" height="26" alt="">Event Hub</a>
    <?php if ($view === 'qr'): ?>
    <div id="code" data-tag="<?= escape($tag) ?>" hidden>
        <h1><?= t('QR code') ?></h1>
        <canvas id="qr" role="img" aria-label="<?= t('QR code with the tag link') ?>"></canvas>
        <p class="hint"><?= t('The code holds the tag link. Scan it with the camera instead of an NFC tag.') ?></p>
        <a id="download" class="primary"><?= t('Download image') ?></a>
        <button id="print"><?= t('Print') ?></button>
    </div>
    <?php else: ?>
    <div class="signal" aria-hidden="true">
        <svg viewBox="0 0 48 48"><circle cx="24" cy="24" r="3" fill="currentColor"/>
            <path d="M17 17a10 10 0 0 0 0 14m14-14a10 10 0 0 1 0 14M12 12a17 17 0 0 0 0 24m24-24a17 17 0 0 1 0 24M7 7a24 24 0 0 0 0 34M41 7a24 24 0 0 1 0 34"/>
        </svg>
    </div>
    <div id="pair" data-tag="<?= escape($tag) ?>" <?= $view === 'edit' ? 'data-edit' : '' ?> hidden>
        <h1 id="title"><?= t('New tag') ?></h1>
        <a id="tag-guide" href="<?= nfcGuideUrl() ?>" target="_blank" rel="noopener noreferrer">
            <?= t('How to make an NFC tag') ?>
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M6 18 18 6M7 6h11v11"/></svg>
        </a>
        <form id="connect">
            <label for="name"><?= t('Name') ?></label>
            <input id="name" maxlength="80" placeholder="<?= escape($tag) ?>" autocomplete="off">
            <label for="target"><?= t('Link <span>(optional)</span>') ?></label>
            <input type="text" inputmode="url" id="target" placeholder="<?= t('example.com') ?>" autocomplete="off" autocapitalize="none" spellcheck="false">
            <button class="primary"><?= t('Save tag') ?></button>
        </form>
        <p class="hint"><?= t('The tag is saved in this browser. You can add a link later.') ?></p>
    </div>
    <div id="saved" hidden>
        <h1><?= t('Tag linked') ?></h1>
        <p><?= t('The next scan of the tag opens {host}.', ['host' => '<strong id="host"></strong>']) ?></p>
        <a id="try" class="primary" href="/tag/<?= rawurlencode($tag) ?>"><?= t('Try the tag') ?></a>
        <a href="/"><?= t('My tags') ?></a>
    </div>
    <div id="forward" hidden>
        <h1 id="forward-title"><?= t('Tag') ?></h1>
        <p><?= t('Sending you on to {link} in {time}.', ['link' => '<a id="destination"></a>', 'time' => '<span id="countdown"></span>']) ?></p>
        <a id="edit" href="/tag/<?= rawurlencode($tag) ?>/edit"><?= t('Edit tag') ?></a>
    </div>
    <?php endif ?>
    <p id="notice" role="status"></p>
    <div id="share" hidden>
        <button id="address"><?= t('Copy tag link') ?></button>
        <a id="code-link"><?php qrIcon() ?><?= t('Show QR code') ?></a>
    </div>
    <noscript><?= t('Turn on JavaScript to use tags.') ?></noscript>
    <?php endif ?>
    <?php copyFallback() ?>
</main>
</body>
</html>
    <?php
    exit;
}

function externalIcon(): void
{
    ?><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M6 18 18 6M7 6h11v11"/></svg><?php
}

function qrIcon(): void
{
    ?><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><path d="M14 14h3v3m4-3v3m-7 4h3m4 0v-.01"/></svg><?php
}

function copyFallback(): void
{
    ?>
    <p id="error" role="alert"></p>
    <div id="manual" hidden>
        <label for="copyText"><?= t('Copy the text manually') ?></label>
        <textarea id="copyText" rows="3" readonly></textarea>
        <button id="close"><?= t('Done') ?></button>
    </div>
    <?php
}

function showPage(string $path, array $appearance, ?array $event = null, ?string $tag = null): never
{
    $name = escape($appearance['name']);
    $color = escape($appearance['background_color']);
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!doctype html>
<html lang="<?= language() ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="<?= $color ?>">
    <meta name="apple-mobile-web-app-capable" content="no">
    <meta name="apple-mobile-web-app-title" content="<?= $name ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= $path ?>/icon.png">
    <link rel="icon" href="<?= $path ?>/icon.png">
    <link rel="stylesheet" href="/app.css">
    <?php if ($event === null): ?>
    <link rel="manifest" href="<?= $path ?>/manifest.webmanifest">
    <link rel="stylesheet" href="/tags.css">
    <link rel="stylesheet" href="/setup.css">
    <script type="module" src="/setup.js"></script>
    <?php else: ?>
    <script src="/app.js" defer></script>
    <?php endif ?>
    <title><?= $name ?></title>
</head>
<body>
<?php if ($event === null): ?>
    <?php require __DIR__ . '/setup.php'; ?>
<?php else: ?>
<?php
    // On a toggle the receipt names the event's state, and each new event says which state it gets.
    $words = toggleWords($appearance['toggle']);
    $state = $words ? $event['state'] : null;
    $record = fn(?bool $next) => escape($path . stateQuery($next, $tag));
?>
<main>
    <img src="<?= $path ?>/icon.png" width="100" height="100" alt="">
    <h1><?= $name ?></h1>
    <?php if ($event['deleted']): ?>
    <p class="deleted">✕ <?= t('Deleted') ?></p>
    <?php elseif ($state === null): ?>
    <p class="success">✓ <?= t('Recorded') ?></p>
    <?php else: ?>
    <p class="success">✓ <?= $words[$state]['done'] ?></p>
    <?php endif ?>
    <time datetime="<?= $event['timestamp'] ?>"><?= substr($event['timestamp'], 11, 8) ?> UTC</time>
    <p id="date"><?= substr($event['timestamp'], 0, 10) ?></p>
    <div class="choices">
        <?php if (!$event['deleted']): ?>
        <form method="post" action="<?= "$path/undo?key={$event['key']}" . ($tag === null ? '' : "&amp;tag=$tag") ?>">
            <button><?= t('Undo') ?></button>
        </form>
        <?php endif ?>
        <?php if ($state === null): ?>
        <a href="<?= $record(null) ?>"><?= $event['deleted'] ? t('Record again') : t('Repeat') ?></a>
        <?php else: ?>
        <?php // After Undo there is no state to be the opposite of, so offer both. ?>
        <?php foreach ([false, true] as $next): ?>
        <?php if ($event['deleted'] || $next !== $state): ?>
        <a href="<?= $record($next) ?>"><?= $words[$next]['do'] ?></a>
        <?php endif ?>
        <?php endforeach ?>
        <?php endif ?>
    </div>
    <?php if ($state !== null && !$event['deleted']): ?>
    <a class="same" href="<?= $record($state) ?>"><?= $words[$state]['again'] ?></a>
    <?php endif ?>
    <?php if ($tag !== null): ?>
    <a class="tag" href="/tag/<?= $tag ?>/edit"><?= t('Edit tag') ?></a>
    <?php endif ?>
</main>
<?php endif ?>
</body>
</html>
    <?php
    exit;
}

// The words for the true and the false state of a toggle: what happened, the button for it,
// and the button to repeat it. PHP turns the keys true and false into 1 and 0.
function toggleWords(?string $toggle): array
{
    return match ($toggle) {
        'on-off' => [
            true => ['done' => t('Switched on'), 'do' => t('Switch on'), 'again' => t('Switch on once more')],
            false => ['done' => t('Switched off'), 'do' => t('Switch off'), 'again' => t('Switch off once more')],
        ],
        'start-stop' => [
            true => ['done' => t('Started'), 'do' => t('Start'), 'again' => t('Start once more')],
            false => ['done' => t('Stopped'), 'do' => t('Stop'), 'again' => t('Stop once more')],
        ],
        default => [],
    };
}

function showPageError(string $title, ?string $message = null): never
{
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!doctype html>
<html lang="<?= language() ?>">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/app.css">
<title><?= escape($title) ?> · Event Hub</title>
<main>
    <h1><?= escape($title) ?></h1>
    <?php if ($message !== null): ?>
    <p><?= escape($message) ?></p>
    <?php endif ?>
    <a href="/"><?= t('Go to the home page') ?></a>
</main>
</html>
    <?php
    exit;
}
