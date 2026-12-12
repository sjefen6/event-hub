#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
export COMPOSE_FILE=compose.yaml:tests/compose.yaml
export TEST_ADMIN_PASSWORD="$(openssl rand -hex 32)"
export COMPOSE_PROJECT_NAME="event-hub-test-$$"
export PORT=0
export BASE_URL=http://test.local
export DB_PASSWORD="$(openssl rand -hex 32)"
trap 'docker compose down --volumes --rmi local' EXIT
docker compose up --build --wait
python3 tests/integration.py "$(docker compose port web 80)"
python3 tests/provision.py
event_count() {
    docker compose exec -T web php -r '
        require "/var/www/src/config.php";
        echo connectDatabase()->query("SELECT COUNT(*) FROM events " . $argv[1])->fetchColumn();
    ' "$1"
}
current=$(event_count "WHERE expires_at > UTC_TIMESTAMP(3)")
test "$current" -gt 0
docker compose exec -T web php /var/www/install.php
docker compose exec -T web php /var/www/install.php --cron
docker compose exec -T web php /var/www/cleanup.php
test "$(event_count "")" -eq "$current"
echo "OK: rerunning the installer preserves current data, cron removes expired events"
