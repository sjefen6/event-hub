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
assert "app user" in plan and "config.php" in plan and "Press Enter" not in plan
assert "Cancelled" in web(*cli, expected=1)
assert "Cancelled" in web(*cli, stdin="stop\n", expected=1)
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
    $db->exec('DROP TABLE events');
    try {
        $db->exec('CREATE DATABASE myXhub');
        throw new RuntimeException('Unexpected access outside own database');
    } catch (PDOException $error) {
        if ($error->errorInfo[1] !== 1044) throw $error;
    }
""", stdin=password + "\n")
digest = web("sha256sum", "/tmp/app/config.php")
assert "existing configuration" in web(*cli, "--dry-run")
assert "Cancelled" in web(*cli, expected=1)
web("php", "-r", """
    require '/tmp/app/src/config.php';
    if (connectDatabase()->query("SHOW TABLES LIKE 'events'")->fetchColumn()) {
        throw new RuntimeException('Preview or cancellation unexpectedly changed the database');
    }
""")
web(*cli, "--yes")
web("php", "-r", """
    require '/tmp/app/src/config.php';
    if (!connectDatabase()->query("SHOW TABLES LIKE 'events'")->fetchColumn()) {
        throw new RuntimeException('Missing table was not recreated');
    }
""")
assert web("sha256sum", "/tmp/app/config.php") == digest
# Tables from an earlier version get the new columns, and their rows are kept.
web("php", "-r", """
    require '/tmp/app/src/config.php';
    $db = connectDatabase();
    $db->exec('ALTER TABLE events DROP KEY by_key, DROP COLUMN event_key, DROP COLUMN deleted_at, DROP COLUMN state');
    $db->exec('ALTER TABLE endpoints DROP COLUMN toggle');
    $db->exec("INSERT INTO users (id, guid_hash) VALUES (1, REPEAT('a', 32))");
    $db->exec("INSERT INTO endpoints (id, user_id, hook_guid, name, emoji, background_color, icon)
               VALUES ('e', 1, 'h', 'Old', 'x', '#000000', '')");
    $db->exec("INSERT INTO events (user_id, id, endpoint_id) VALUES (1, 1, 'e')");
""")
web(*cli, "--yes")
web(*cli, "--yes")
web("php", "-r", """
    require '/tmp/app/src/config.php';
    $db = connectDatabase();
    $old = $db->query('SELECT event_key, deleted_at, state, toggle FROM events JOIN endpoints')->fetchAll();
    if ($old !== [['event_key' => null, 'deleted_at' => null, 'state' => null, 'toggle' => null]]
        || !$db->query("SHOW INDEX FROM events WHERE Key_name = 'by_key' AND Non_unique = 0")->fetch()) {
        throw new RuntimeException('The upgrade did not add the new columns');
    }
""")
print("OK: CLI provisioning, scoped database privileges, unattended reinstall and upgrade")
