"""Exercise a clean CLI installation and a subsequent unattended upgrade."""
import os
import subprocess

password = os.environ["TEST_ADMIN_PASSWORD"]


def web(*command, stdin="", expected=0):
    result = subprocess.run(
        ["docker", "compose", "exec", "-T", "--user", "www-data", "web", *command],
        input=stdin, text=True, capture_output=True,
    )
    output = result.stdout + result.stderr
    assert password not in output
    assert result.returncode == expected, output
    return output


def install(name, expected=0):
    return web("env", "-u", "DB_USER", "php", "/tmp/app/install.php",
               stdin=f"\nhttps://test.local\n\n{name}\nroot\n{password}\n", expected=expected)


web("sh", "-ec", "mkdir /tmp/app; cd /var/www; cp -r install.php src assets database /tmp/app/")
cli = ("env", "-u", "DB_USER", "php", "/tmp/app/install.php")
plan = web(*cli, "--dry-run")
assert "appbruker" in plan and "config.php" in plan and "Trykk Enter" not in plan
assert "Avbrutt" in web(*cli, expected=1)
assert "Avbrutt" in web(*cli, stdin="stopp\n", expected=1)
install("event_hub", expected=1)  # The standard test installation already contains tables.
web("test", "!", "-e", "/tmp/app/config.php")
install("my_hub")
web("php", "-r", """
    require '/tmp/app/src/config.php';
    $file = '/tmp/app/config.php';
    $config = config();
    if (($config['db_user'] !== 'my_hub') || (fileperms($file) & 0777) !== 0600
        || strlen($config['db_password']) < 48 || str_contains(file_get_contents($file), trim(fgets(STDIN)))) {
        throw new RuntimeException('Invalid generated configuration');
    }
    $db = connectDatabase();
    $db->exec('CREATE TABLE upgrade_test (id INT)');
    $db->exec('ALTER TABLE upgrade_test ADD new_col INT');
    $db->exec('DROP TABLE upgrade_test');
    $db->exec('CREATE EVENT purge_expired_events ON SCHEDULE EVERY 1 DAY DO SELECT 1');
    try {
        $db->exec('CREATE DATABASE myXhub');
        throw new RuntimeException('Unexpected access outside own database');
    } catch (PDOException $error) {
        if ($error->errorInfo[1] !== 1044) throw $error;
    }
""", stdin=password + "\n")
digest = web("sha256sum", "/tmp/app/config.php")
assert "eksisterende konfigurasjon" in web(*cli, "--dry-run")
assert "Avbrutt" in web(*cli, expected=1)
web("php", "-r", """
    require '/tmp/app/src/config.php';
    if (!connectDatabase()->query('SHOW EVENTS')->fetchColumn()) {
        throw new RuntimeException('Preview or cancellation unexpectedly changed the database');
    }
""")
web(*cli, "--yes")
web("php", "-r", """
    require '/tmp/app/src/config.php';
    if (connectDatabase()->query('SHOW EVENTS')->fetchColumn()) {
        throw new RuntimeException('Legacy cleanup event still exists');
    }
""")
assert web("sha256sum", "/tmp/app/config.php") == digest
print("OK: CLI provisioning, scoped database privileges, unattended reinstall")
