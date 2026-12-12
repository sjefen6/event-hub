<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/src/config.php';
require __DIR__ . '/src/input.php';
require __DIR__ . '/src/provision.php';

if ($argc > 2 || ($argc === 2 && $argv[1] !== '--cron')) {
    fwrite(STDERR, "Bruk php install.php [--cron]\n");
    exit(1);
}
$cron = in_array('--cron', $argv, true);

function checkScheduler(PDO $db, bool $cron): void
{
    if (!$cron && $db->query('SELECT @@event_scheduler')->fetchColumn() !== 'ON') {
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
        checkScheduler($db, $cron);
    } else {
        $db = provisionDatabase($cron);
    }

    $db->exec(file_get_contents(__DIR__ . '/database/schema.sql'));
    echo "Tabellene i " . config()['db_name'] . " er klare.\n";

    if ($cron) {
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
