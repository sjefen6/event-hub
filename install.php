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
if ($argc > 2 || !in_array($mode, ['', '--dry-run', '--yes'], true)) {
    fwrite(STDERR, "Bruk php install.php [--dry-run|--yes]\n");
    exit(1);
}

$hasFile = is_file(__DIR__ . '/config.php');
$configured = $hasFile || getenv('DB_USER') !== false;
if ($mode !== '--yes') {
    if ($configured) {
        $source = $hasFile ? 'config.php' : 'miljøvariablene';
        echo <<<PLAN
Event Hub med eksisterende konfigurasjon
  1. Skriptet leser databaseinnloggingen fra $source.
  2. Det oppretter manglende tabeller for brukere, knapper og hendelser.
  3. Det fjerner den gamle slettejobben purge_expired_events hvis den finnes.

Eksisterende data, databasebruker og konfigurasjon beholdes.

PLAN;
    } else {
        echo <<<PLAN
Første installasjon av Event Hub
  1. Du oppgir domenet, databaseverten og navnet på databasen og appbrukeren.
  2. Skriptet ber om brukernavn og passord for en databaseadministrator.
     Denne innloggingen brukes bare under installasjonen og lagres ikke.
  3. Det oppretter databasen eller bruker en tom database med samme navn.
  4. Det oppretter en ny appbruker med full tilgang bare til denne databasen.
  5. Det lagrer adressen og appens innlogging med et nytt, tilfeldig passord
     i config.php utenfor public/. Bare fileieren får lesetilgang.
  6. Det oppretter tabeller for brukere, knapper og hendelser.

Hvis databasen har tabeller eller appbrukeren finnes fra før, stopper installasjonen.

PLAN;
    }
    if ($mode === '--dry-run') {
        exit("Kun forhåndsvisning. Ingen passord er lest og ingen endringer er gjort.\n");
    }
    fwrite(STDOUT, "\nTrykk Enter for å fortsette, eller Ctrl+C for å avbryte. ");
    $answer = fgets(STDIN);
    if ($answer === false || rtrim($answer, "\r\n") !== '') {
        fwrite(STDERR, "Avbrutt. Ingen endringer er gjort.\n");
        exit(1);
    }
}

try {
    foreach (['pdo_mysql', 'gd', 'zip'] as $extension) {
        if (!extension_loaded($extension)) {
            throw new RuntimeException("PHP mangler utvidelsen $extension.");
        }
    }
    iconPng('☕', '#FEC78B');
    $db = $configured ? connectDatabase() : provisionDatabase();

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
