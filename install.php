<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/src/config.php';
require __DIR__ . '/src/language.php';
require __DIR__ . '/src/input.php';
require __DIR__ . '/src/provision.php';

$mode = $argv[1] ?? '';
if ($argc > 2 || !in_array($mode, ['', '--dry-run', '--yes'], true)) {
    fwrite(STDERR, "Usage: php install.php [--dry-run|--yes]\n");
    exit(1);
}

$hasFile = is_file(__DIR__ . '/config.php');
$configured = $hasFile || getenv('DB_USER') !== false;
if ($mode !== '--yes') {
    if ($configured) {
        $source = $hasFile ? 'config.php' : 'the environment variables';
        echo <<<PLAN
Event Hub with an existing configuration
  1. The script reads the database credentials from $source.
  2. It creates any missing tables for users, buttons and events.

Existing data, the database user and the configuration are kept.

PLAN;
    } else {
        echo <<<PLAN
First installation of Event Hub
  1. You enter the domain, the database host and the name of the database
     and app user.
  2. The script asks for the user name and password of a database
     administrator. They are used only during installation and are not saved.
  3. It creates the database, or uses an empty database with the same name.
  4. It creates a new app user with full access to this database only.
  5. It saves the address and the app credentials with a new, random password
     in config.php outside public/. Only the file owner can read it.
  6. It creates tables for users, buttons and events.

The installation stops if the database has tables or the app user already exists.

PLAN;
    }
    if ($mode === '--dry-run') {
        exit("Preview only. No password was read and nothing was changed.\n");
    }
    fwrite(STDOUT, "\nPress Enter to continue, or Ctrl+C to cancel. ");
    $answer = fgets(STDIN);
    if ($answer === false || rtrim($answer, "\r\n") !== '') {
        fwrite(STDERR, "Cancelled. Nothing was changed.\n");
        exit(1);
    }
}

try {
    foreach (['pdo_mysql', 'gd', 'zip'] as $extension) {
        if (!extension_loaded($extension)) {
            throw new RuntimeException("PHP is missing the $extension extension.");
        }
    }
    iconPng('☕', '#FEC78B');
    $db = $configured ? connectDatabase() : provisionDatabase();

    $db->exec(file_get_contents(__DIR__ . '/database/schema.sql'));
    echo "The tables in " . config()['db_name'] . " are ready.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "The installation did not finish. " . $error->getMessage() . "\n");
    exit(1);
}
