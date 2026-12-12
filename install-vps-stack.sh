#!/usr/bin/env bash
set -euo pipefail

# vps-stack mounts ./www as /var/www in the apache-php service.
cd "$(dirname "$0")/../.."
app=www/event-hub
if [[ ! -f compose.yaml || ! -f $app/install.php ]]; then
    echo "Legg Event Hub i www/event-hub under vps-stack." >&2
    exit 1
fi

domain=${1:-}
if [[ $# -gt 1 || (-n $domain && ! $domain =~ ^[a-zA-Z0-9]([a-zA-Z0-9.-]*[a-zA-Z0-9])?$) ]]; then
    echo "Bruk install-vps-stack.sh [events.example.no]" >&2
    exit 1
fi

installer=(docker compose exec -T --user www-data apache-php php /var/www/event-hub/install.php)
if [[ -f $app/config.php ]]; then
    echo "Bruker domenet og databasebrukeren fra config.php."
    exec "${installer[@]}" </dev/null
fi

if [[ -z $domain ]]; then
    echo "Oppgi domenet ved første installasjon, f.eks. install-vps-stack.sh events.example.no" >&2
    exit 1
fi
secret=secrets/db-root-password.txt
if [[ ! -r $secret || ! -s $secret ]]; then
    echo "Kan ikke lese et passord fra $secret." >&2
    exit 1
fi

# Supply the interactive answers through stdin. Only the installer sees the password.
{
    printf '%s\n' "https://$domain" db event_hub root
    cat "$secret"
} | "${installer[@]}"
