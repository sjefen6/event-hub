<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/src/config.php';
require __DIR__ . '/src/input.php';
require __DIR__ . '/src/provision.php';

if ($argc !== 1) {
    fwrite(STDERR, "Bruk php install.php\n");
    exit(1);
}

try {
    foreach (['pdo_mysql', 'gd', 'zip'] as $extension) {
        if (!extension_loaded($extension)) {
            throw new RuntimeException("PHP mangler utvidelsen $extension.");
        }
    }
    iconPng('☕', '#FEC78B');
    $db = file_exists(__DIR__ . '/config.php') || getenv('DB_USER') !== false
        ? connectDatabase()
        : provisionDatabase();

    $db->exec(file_get_contents(__DIR__ . '/database/schema.sql'));
    // Older installations used a MariaDB event. New installs need no EVENT privilege.
    if ($db->query("SELECT 1 FROM information_schema.EVENTS
        WHERE EVENT_SCHEMA = DATABASE() AND EVENT_NAME = 'purge_expired_events'")->fetchColumn()) {
        $db->exec('DROP EVENT IF EXISTS purge_expired_events');
    }
    echo "Tabellene i " . config()['db_name'] . " er klare.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "Installasjonen er ikke fullført. " . $error->getMessage() . "\n");
    exit(1);
}
