<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/src/config.php';
require __DIR__ . '/src/input.php';
require __DIR__ . '/src/provision.php';

$mode = $argv[1] ?? '';
if ($argc > 2 || !in_array($mode, ['', '--cron', '--auto'], true)) {
    fwrite(STDERR, "Bruk php install.php [--cron|--auto]\n");
    exit(1);
}

function schedulerEnabled(PDO $db): bool
{
    return $db->query('SELECT @@event_scheduler')->fetchColumn() === 'ON';
}

function checkScheduler(PDO $db, string $mode): void
{
    if ($mode === '' && !schedulerEnabled($db)) {
        throw new RuntimeException('MariaDBs jobbplanlegger er slått av. Aktiver den eller bruk --cron.');
    }
}

try {
    foreach (['pdo_mysql', 'gd', 'zip'] as $extension) {
        if (!extension_loaded($extension)) {
            throw new RuntimeException("PHP mangler utvidelsen $extension.");
        }
    }
    iconPng('☕', '#FEC78B');
    if (file_exists(__DIR__ . '/config.php') || getenv('DB_USER') !== false) {
        $db = connectDatabase();
        checkScheduler($db, $mode);
    } else {
        $db = provisionDatabase($mode);
    }

    $db->exec(file_get_contents(__DIR__ . '/database/schema.sql'));
    echo "Tabellene i " . config()['db_name'] . " er klare.\n";

    if ($mode === '--cron' || ($mode === '--auto' && !schedulerEnabled($db))) {
        echo "Sett opp cron for å kjøre php " . __DIR__ . "/cleanup.php hvert minutt.\n";
        exit(0);
    }

    $db->exec(file_get_contents(__DIR__ . '/database/purge.sql'));
    $status = $db->query("SELECT STATUS FROM information_schema.EVENTS
        WHERE EVENT_SCHEMA = DATABASE() AND EVENT_NAME = 'purge_expired_events'")->fetchColumn();
    if ($status !== 'ENABLED') {
        throw new RuntimeException('Kontroller at purge_expired_events er aktiv i MariaDB.');
    }
    echo "MariaDB sletter utløpte hendelser hvert minutt.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "Installasjonen er ikke fullført. " . $error->getMessage() . "\n");
    exit(1);
}
