<?php
declare(strict_types=1);

function escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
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
    <?php if ($timestamp === null): ?>
    <link rel="manifest" href="<?= $path ?>/manifest.webmanifest">
    <?php endif ?>
    <link rel="stylesheet" href="/app.css">
    <script src="/app.js" defer></script>
    <title><?= $name ?></title>
</head>
<body>
<main>
    <img src="<?= $path ?>/icon.png" width="100" height="100" alt="">
    <h1><?= $name ?></h1>
    <?php if ($timestamp === null): ?>
    <section>
        <h2>Legg til på Hjem-skjermen</h2>
        <ol>
            <li>Trykk på <strong>Del</strong> <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M12 15V2m-5 5 5-5 5 5M7 10H4v12h16V10h-3"/></svg> i Safari.</li>
            <li>Velg <strong>Legg til på Hjem-skjerm</strong>.</li>
            <li>Slå av <strong>Åpne som nettapp</strong> hvis du får valget.</li>
            <li>Trykk på <strong>Legg til</strong>.</li>
        </ol>
    </section>
    <p>Ett trykk på ikonet registrerer «<?= $name ?>».</p>
    <?php else: ?>
    <p class="success">✓ Registrert</p>
    <time datetime="<?= escape($timestamp) ?>"><?= escape(substr($timestamp, 11, 8)) ?> UTC</time>
    <p id="date"><?= escape(substr($timestamp, 0, 10)) ?></p>
    <?php endif ?>
</main>
</body>
</html>
    <?php
    exit;
}

function showPageError(string $message): never
{
    header('Content-Type: text/html; charset=utf-8');
    ?>
<!doctype html>
<html lang="nb">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="stylesheet" href="/app.css">
<title>Event Hub</title>
<main><h1>Noe gikk galt</h1><p><?= escape($message) ?></p></main>
</html>
    <?php
    exit;
}
