<?php
declare(strict_types=1);

function prompt(string $label, string $default = '', bool $secret = false): string
{
    if (stream_isatty(STDIN)) {
        fwrite(STDOUT, $label . ($default === '' ? '' : " [$default]") . ': ');
    }
    $hide = $secret && stream_isatty(STDIN);
    if ($hide) {
        if (!is_callable('exec')) {
            throw new RuntimeException('The terminal does not support hidden input. Use config.php.');
        }
        exec('stty -echo', $output, $status);
        if ($status !== 0) {
            throw new RuntimeException('Could not hide the password.');
        }
    }
    try {
        $line = fgets(STDIN);
    } finally {
        if ($hide) {
            exec('stty echo');
            fwrite(STDOUT, "\n");
        }
    }
    if ($line === false) {
        throw new RuntimeException('The input was interrupted.');
    }
    $value = $secret ? rtrim($line, "\r\n") : trim($line);
    return $value === '' ? $default : $value;
}

function adminConnection(string $host): PDO
{
    $user = prompt('Database user for the installation', 'root');
    $password = prompt('Password for the installation user', secret: true);
    return new PDO("mysql:host=$host;charset=utf8mb4", $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
}

function saveConfig(array $settings): void
{
    $path = dirname(__DIR__) . '/config.php';
    $content = "<?php\nreturn " . var_export($settings, true) . ";\n";
    $mask = umask(0077);
    try {
        $file = @fopen($path, 'xb');
    } finally {
        umask($mask);
    }
    if (!$file) {
        throw new RuntimeException('Could not create config.php. Check the file permissions and whether the file exists.');
    }
    $written = fwrite($file, $content);
    if (!fclose($file) || $written !== strlen($content)) {
        unlink($path);
        throw new RuntimeException('Could not save config.php.');
    }
}

function provisionDatabase(): PDO
{
    $url = prompt('Public address, e.g. https://events.example.com');
    $host = prompt('MariaDB host', 'db');
    $name = prompt('Name of the new database and app user', 'event_hub');
    if (!preg_match('/\A[a-zA-Z0-9_]{1,64}\z/', $name) || str_contains($host, ';')) {
        throw new RuntimeException('Invalid host or name. Use letters, digits and underscores in the database name.');
    }
    $settings = validateConfig([
        'base_url' => $url,
        'db_host' => $host,
        'db_name' => $name,
        'db_user' => $name,
        'db_password' => bin2hex(random_bytes(32)),
    ]);

    $admin = adminConnection($host);
    $admin->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4");
    $admin->exec("USE `$name`");
    if ($admin->query('SHOW TABLES')->fetchColumn() !== false) {
        throw new RuntimeException('The database is not empty. Choose another name or use the existing config.php.');
    }

    // Database-level GRANT interprets underscores as single-character wildcards.
    $scope = str_replace('_', '\\_', $name);
    $account = "'$name'@'%'";
    $admin->exec("CREATE USER $account IDENTIFIED BY " . $admin->quote($settings['db_password']));
    try {
        $admin->exec("GRANT ALL PRIVILEGES ON `$scope`.* TO $account");
        $app = connectDatabase($settings);
        if ($app->query('SELECT CURRENT_USER()')->fetchColumn() !== "$name@%") {
            throw new RuntimeException('Another MariaDB account matches this host.');
        }
        saveConfig($settings);
    } catch (Throwable $error) {
        // Only the account just created by this run may be removed.
        $admin->exec("DROP USER $account");
        throw $error;
    }
    echo "Created $name and saved the app credentials in config.php.\n";
    return $app;
}
