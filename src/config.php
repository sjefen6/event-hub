<?php
declare(strict_types=1);

function config(): array
{
    static $config;
    if (isset($config)) {
        return $config;
    }

    $file = dirname(__DIR__) . '/config.php';
    $settings = is_file($file) ? require $file : [
        'base_url' => getenv('BASE_URL'),
        'db_host' => getenv('DB_HOST'),
        'db_name' => getenv('DB_NAME'),
        'db_user' => getenv('DB_USER'),
        'db_password' => getenv('DB_PASSWORD'),
    ];
    return $config = validateConfig($settings);
}

function validateConfig(array $settings): array
{
    foreach (['base_url', 'db_host', 'db_name', 'db_user', 'db_password'] as $key) {
        if (!is_string($settings[$key] ?? null) || trim($settings[$key]) === '') {
            throw new RuntimeException("Missing $key. Check config.php or the environment variables.");
        }
    }

    $settings['base_url'] = rtrim($settings['base_url'], '/');
    if (!filter_var($settings['base_url'], FILTER_VALIDATE_URL)
        || !preg_match('~^https?://[^/?#@]+$~D', $settings['base_url'])) {
        throw new RuntimeException('base_url must be an HTTP(S) address without a path.');
    }
    return $settings;
}

function connectDatabase(?array $config = null): PDO
{
    $config ??= config();
    $db = new PDO(
        'mysql:host=' . $config['db_host'] . ';dbname=' . $config['db_name'] . ';charset=utf8mb4',
        $config['db_user'],
        $config['db_password'],
        [
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]
    );
    $db->exec("SET time_zone = '+00:00'");
    return $db;
}
