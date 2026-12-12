<?php
declare(strict_types=1);

function prompt(string $label, string $default = '', bool $secret = false): string
{
    fwrite(STDOUT, $label . ($default === '' ? '' : " [$default]") . ': ');
    $hide = $secret && stream_isatty(STDIN);
    if ($hide) {
        if (!is_callable('exec')) {
            throw new RuntimeException('Terminalen støtter ikke skjult inntasting. Bruk config.php.');
        }
        exec('stty -echo', $output, $status);
        if ($status !== 0) {
            throw new RuntimeException('Kunne ikke skjule passordet.');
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
        throw new RuntimeException('Inntastingen ble avbrutt.');
    }
    $value = $secret ? rtrim($line, "\r\n") : trim($line);
    return $value === '' ? $default : $value;
}

function adminConnection(string $host): PDO
{
    $user = prompt('Databasebruker for installasjonen', 'root');
    $password = prompt('Passord for installasjonsbrukeren', secret: true);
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
        throw new RuntimeException('Kunne ikke opprette config.php. Kontroller filrettighetene og om filen finnes.');
    }
    $written = fwrite($file, $content);
    if (!fclose($file) || $written !== strlen($content)) {
        unlink($path);
        throw new RuntimeException('Kunne ikke lagre config.php.');
    }
}

function provisionDatabase(string $mode): PDO
{
    echo "Ny installasjon av Event Hub\n";
    $url = prompt('Offentlig adresse, f.eks. https://events.example.no');
    $host = prompt('MariaDB-vert', 'db');
    $name = prompt('Navn på ny database og appbruker', 'event_hub');
    if (!preg_match('/\A[a-zA-Z0-9_]{1,64}\z/', $name) || str_contains($host, ';')) {
        throw new RuntimeException('Ugyldig vert eller navn. Bruk bokstaver, tall og understrek i databasenavnet.');
    }
    $settings = validateConfig([
        'base_url' => $url,
        'db_host' => $host,
        'db_name' => $name,
        'db_user' => $name,
        'db_password' => bin2hex(random_bytes(32)),
    ]);

    $admin = adminConnection($host);
    checkScheduler($admin, $mode);
    $admin->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4");
    $admin->exec("USE `$name`");
    if ($admin->query('SHOW TABLES')->fetchColumn() !== false) {
        throw new RuntimeException('Databasen er ikke tom. Velg et annet navn eller bruk eksisterende config.php.');
    }

    // Database-level GRANT interprets underscores as single-character wildcards.
    $scope = str_replace('_', '\\_', $name);
    $account = "'$name'@'%'";
    $admin->exec("CREATE USER $account IDENTIFIED BY " . $admin->quote($settings['db_password']));
    try {
        $admin->exec("GRANT ALL PRIVILEGES ON `$scope`.* TO $account");
        $app = connectDatabase($settings);
        if ($app->query('SELECT CURRENT_USER()')->fetchColumn() !== "$name@%") {
            throw new RuntimeException('En annen MariaDB-konto matcher denne verten.');
        }
        saveConfig($settings);
    } catch (Throwable $error) {
        // Only the account just created by this run may be removed.
        $admin->exec("DROP USER $account");
        throw $error;
    }
    echo "Opprettet $name og lagret appens innlogging i config.php.\n";
    return $app;
}
