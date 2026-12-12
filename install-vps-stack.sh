#!/usr/bin/env bash
set -euo pipefail

# vps-stack mounts ./www as /var/www in the apache-php service.
cd "$(dirname "$0")/../.."
app=www/event-hub
if [[ ! -f compose.yaml || ! -f $app/install.php ]]; then
    echo "Legg Event Hub i www/event-hub under vps-stack." >&2
    exit 1
fi

mode=
case ${1:-} in
    --dry-run|--yes) mode=$1; shift ;;
esac
domain=${1:-}
if [[ $# -gt 1 || (-n $domain && ! $domain =~ ^[a-zA-Z0-9]([a-zA-Z0-9.-]*[a-zA-Z0-9])?$) ]]; then
    echo "Bruk install-vps-stack.sh [--dry-run|--yes] [events.example.no]" >&2
    exit 1
fi

secret=secrets/db-root-password.txt
if [[ -f $app/config.php ]]; then
    upgrade=true
    cat <<EOF_PLAN
Oppdatering av Event Hub
  1. Skriptet leser domenet og databaseinnloggingen fra $app/config.php.
  2. Det oppretter manglende tabeller for brukere, knapper og hendelser.
  3. Det fjerner den gamle slettejobben purge_expired_events hvis den finnes.

Eksisterende data, databasebruker og config.php beholdes.
Skriptet leser ikke root-passordet. Et oppgitt domene ignoreres.
EOF_PLAN
else
    upgrade=false
    if [[ -z $domain ]]; then
        echo "Oppgi domenet ved første installasjon, f.eks. install-vps-stack.sh events.example.no" >&2
        exit 1
    fi
    cat <<EOF_PLAN
Første installasjon av Event Hub på https://$domain
  1. Skriptet leser MariaDBs root-passord fra $secret på verten.
     Det sendes til installasjonsprogrammet i apache-php og lagres ikke der.
  2. Det oppretter databasen event_hub på db eller bruker den hvis den er tom.
  3. Det oppretter brukeren event_hub med full tilgang bare til denne databasen.
  4. Det lagrer domenet, brukernavnet og et nytt, tilfeldig passord i
     $app/config.php. Bare fileieren (www-data) får lesetilgang.
  5. Det oppretter tabeller for brukere, knapper og hendelser.

Hvis databasen har tabeller eller brukeren finnes fra før, stopper installasjonen.
EOF_PLAN
fi
echo "Apache, DNS og sertifikater endres ikke."
if [[ $mode == --dry-run ]]; then
    echo "Kun forhåndsvisning. Ingen passord er lest og ingen endringer er gjort."
    exit 0
fi

if [[ $mode != --yes ]]; then
    printf '\nTrykk Enter for å fortsette, eller Ctrl+C for å avbryte. '
    if ! IFS= read -r answer || [[ -n $answer ]]; then
        echo "Avbrutt. Ingen endringer er gjort." >&2
        exit 1
    fi
fi

# The operator has already confirmed here. Do not consume an answer from the pipe.
installer=(docker compose exec -T --user www-data apache-php php /var/www/event-hub/install.php --yes)
if [[ $upgrade == true ]]; then
    exec "${installer[@]}" </dev/null
fi

if [[ ! -r $secret || ! -s $secret ]]; then
    echo "Kan ikke lese et passord fra $secret." >&2
    exit 1
fi

# Supply the interactive answers through stdin. Only the installer sees the password.
{
    printf '%s\n' "https://$domain" db event_hub root
    cat "$secret"
} | "${installer[@]}"
