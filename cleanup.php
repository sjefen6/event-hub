<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/src/config.php';

try {
    connectDatabase()->exec('DELETE FROM events WHERE expires_at <= UTC_TIMESTAMP(3)');
} catch (Throwable $error) {
    fwrite(STDERR, "Opprydding feilet. " . $error->getMessage() . "\n");
    exit(1);
}
