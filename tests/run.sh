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
printf '\n' | docker compose exec -T web php /var/www/install.php
