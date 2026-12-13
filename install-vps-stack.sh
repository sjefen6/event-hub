#!/usr/bin/env bash
set -euo pipefail

# vps-stack mounts ./www as /var/www in the apache-php service.
cd "$(dirname "$0")/../.."
app=www/event-hub
if [[ ! -f compose.yaml || ! -f $app/install.php ]]; then
    echo "Put Event Hub in www/event-hub under vps-stack." >&2
    exit 1
fi

mode=
case ${1:-} in
    --dry-run|--yes) mode=$1; shift ;;
esac
domain=${1:-}
if [[ $# -gt 1 || (-n $domain && ! $domain =~ ^[a-zA-Z0-9]([a-zA-Z0-9.-]*[a-zA-Z0-9])?$) ]]; then
    echo "Usage: install-vps-stack.sh [--dry-run|--yes] [events.example.com]" >&2
    exit 1
fi

secret=secrets/db-root-password.txt
if [[ -f $app/config.php ]]; then
    upgrade=true
    cat <<EOF_PLAN
Upgrade of Event Hub
  1. The script reads the domain and the database credentials from
     $app/config.php.
  2. It creates any missing tables for users, buttons and events.

Existing data, the database user and config.php are kept.
The script does not read the root password. A domain argument is ignored.
EOF_PLAN
else
    upgrade=false
    if [[ -z $domain ]]; then
        echo "Give the domain on first installation, e.g. install-vps-stack.sh events.example.com" >&2
        exit 1
    fi
    cat <<EOF_PLAN
First installation of Event Hub at https://$domain
  1. The script reads the MariaDB root password from $secret on the host.
     It is sent to the installer in apache-php and is not saved there.
  2. It creates the database event_hub on db, or uses it if it is empty.
  3. It creates the user event_hub with full access to this database only.
  4. It saves the domain, the user name and a new, random password in
     $app/config.php. Only the file owner (www-data) can read it.
  5. It creates tables for users, buttons and events.

The installation stops if the database has tables or the user already exists.
EOF_PLAN
fi
echo "Apache, DNS and certificates are not changed."
if [[ $mode == --dry-run ]]; then
    echo "Preview only. No password was read and nothing was changed."
    exit 0
fi

if [[ $mode != --yes ]]; then
    printf '\nPress Enter to continue, or Ctrl+C to cancel. '
    if ! IFS= read -r answer || [[ -n $answer ]]; then
        echo "Cancelled. Nothing was changed." >&2
        exit 1
    fi
fi

# The operator has already confirmed here. Do not consume an answer from the pipe.
installer=(docker compose exec -T --user www-data apache-php php /var/www/event-hub/install.php --yes)
if [[ $upgrade == true ]]; then
    exec "${installer[@]}" </dev/null
fi

if [[ ! -r $secret || ! -s $secret ]]; then
    echo "Cannot read a password from $secret." >&2
    exit 1
fi

# Supply the interactive answers through stdin. Only the installer sees the password.
{
    printf '%s\n' "https://$domain" db event_hub root
    cat "$secret"
} | "${installer[@]}"
