<?php
declare(strict_types=1);

const NFC_GUIDE_URL = 'https://github.com/sjefen6/event-hub/blob/main/nfc/README.md';

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function showHome(?string $tag = null, bool $edit = false): never
{
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!doctype html>
<html lang="nb">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $tag === null ? 'Event Hub' : 'NFC-brikke · Event Hub' ?></title>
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
    <p>Registrer hendelser med en webhook, et trykk eller en NFC-brikke.</p>
    <section id="manager" hidden>
        <div class="heading">
            <h2>Mine NFC-brikker</h2>
            <a href="/tag/<?= uuid() ?>">+ Ny brikke</a>
        </div>
        <p id="empty">Skann en brikke eller opprett en ny brikkelenke.</p>
        <ul id="list"></ul>
        <div class="actions">
            <button id="export" hidden>Kopier koblinger</button>
            <button id="import" aria-controls="restore" aria-expanded="false">Importer</button>
        </div>
        <form id="restore" hidden>
            <label for="backup">Lim inn kopierte koblinger</label>
            <textarea id="backup" rows="4" autocomplete="off" spellcheck="false" required></textarea>
            <button class="primary">Importer koblinger</button>
        </form>
        <p id="notice" role="status"></p>
    </section>
    <a class="github" href="https://github.com/sjefen6/event-hub">Se på GitHub <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M6 18 18 6M7 6h11v11"/></svg></a>
    <template id="row">
        <li>
            <a class="edit"><strong></strong><small></small></a>
            <button class="address" title="Kopier brikkelenke">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="8" width="13" height="13" rx="3"/><path d="M15 5a2 2 0 0 0-2-2H6a3 3 0 0 0-3 3v7a2 2 0 0 0 2 2"/></svg>
            </button>
            <button class="delete">Slett</button>
        </li>
    </template>
    <?php else: ?>
    <a class="brand" href="/"><img src="/icon.svg" width="26" height="26" alt="">Event Hub</a>
    <div class="signal" aria-hidden="true">
        <svg viewBox="0 0 48 48"><circle cx="24" cy="24" r="3" fill="currentColor"/>
            <path d="M17 17a10 10 0 0 0 0 14m14-14a10 10 0 0 1 0 14M12 12a17 17 0 0 0 0 24m24-24a17 17 0 0 1 0 24M7 7a24 24 0 0 0 0 34M41 7a24 24 0 0 1 0 34"/>
        </svg>
    </div>
    <div id="pair" data-tag="<?= escape($tag) ?>" <?= $edit ? 'data-edit' : '' ?> hidden>
        <h1 id="title">Ny NFC-brikke</h1>
        <a id="tag-guide" href="<?= NFC_GUIDE_URL ?>" target="_blank" rel="noopener noreferrer">
            Slik lager du en Event Hub-brikke
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M6 18 18 6M7 6h11v11"/></svg>
        </a>
        <form id="connect">
            <label for="name">Navn</label>
            <input id="name" maxlength="80" placeholder="<?= escape($tag) ?>" autocomplete="off">
            <label for="target">Lenke <span>(valgfritt)</span></label>
            <input type="text" inputmode="url" id="target" placeholder="eksempel.no" autocomplete="off" autocapitalize="none" spellcheck="false">
            <button class="primary">Lagre brikke</button>
        </form>
        <p class="hint">Brikken lagres i denne nettleseren. Du kan legge til en lenke senere.</p>
    </div>
    <div id="saved" hidden>
        <h1>Brikken er koblet</h1>
        <p>Neste gang du skanner brikken, åpnes <strong id="host"></strong>.</p>
        <a id="try" class="primary" href="/tag/<?= rawurlencode($tag) ?>">Test brikken</a>
        <a href="/">Mine NFC-brikker</a>
    </div>
    <p id="notice" role="status"></p>
    <button id="address" hidden>Kopier brikkelenke</button>
    <noscript>Slå på JavaScript for å bruke NFC-brikker.</noscript>
    <?php endif ?>
    <?php copyFallback() ?>
</main>
</body>
</html>
    <?php
    exit;
}

function copyFallback(): void
{
    ?>
    <p id="error" role="alert"></p>
    <div id="manual" hidden>
        <label for="copyText">Kopier teksten manuelt</label>
        <textarea id="copyText" rows="3" readonly></textarea>
        <button id="close">Ferdig</button>
    </div>
    <?php
}

function showPage(string $path, array $appearance, ?string $timestamp = null): never
{
    $name = escape($appearance['name']);
    $color = escape($appearance['background_color']);
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!doctype html>
<html lang="nb">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="<?= $color ?>">
    <meta name="apple-mobile-web-app-capable" content="no">
    <meta name="apple-mobile-web-app-title" content="<?= $name ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= $path ?>/icon.png">
    <link rel="icon" href="<?= $path ?>/icon.png">
    <link rel="stylesheet" href="/app.css">
    <?php if ($timestamp === null): ?>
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
<?php if ($timestamp === null): ?>
    <?php require __DIR__ . '/setup.php'; ?>
<?php else: ?>
<main>
    <img src="<?= $path ?>/icon.png" width="100" height="100" alt="">
    <h1><?= $name ?></h1>
    <p class="success">✓ Registrert</p>
    <time datetime="<?= escape($timestamp) ?>"><?= escape(substr($timestamp, 11, 8)) ?> UTC</time>
    <p id="date"><?= escape(substr($timestamp, 0, 10)) ?></p>
</main>
<?php endif ?>
</body>
</html>
    <?php
    exit;
}

function showPageError(string $title, ?string $message = null): never
{
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!doctype html>
<html lang="nb">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/app.css">
<title><?= escape($title) ?> · Event Hub</title>
<main>
    <h1><?= escape($title) ?></h1>
    <?php if ($message !== null): ?>
    <p><?= escape($message) ?></p>
    <?php endif ?>
    <a href="/">Til forsiden</a>
</main>
</html>
    <?php
    exit;
}
