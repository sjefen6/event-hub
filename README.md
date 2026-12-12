<img src="public/icon.svg" width="64" height="64" alt="">

# Event Hub

Event Hub lagrer ett tidsstempel per webhook-kall. En knapp kan brukes fra et
skript, legges på Hjem-skjermen eller kobles til en NFC-brikke.
Du administrerer knapper og henter historikk via API-et.

## Installasjon på webhotell

Bruk Apache 2.4 med `mod_dir`, PHP 8.1 eller nyere med `pdo_mysql`, `gd`
(PNG) og `zip`, samt en egen MariaDB-database. Sett domenets dokumentrot til
`public/`. Apache må tillate `FallbackResource` i `public/.htaccess`
(`AllowOverride Indexes` eller `All`). Applikasjonen kjører på roten av et
domene eller underdomene.

Klon repoet eller last opp `public/`, `src/`, `assets/`, `database/`
og `install.php`. Ta med den skjulte filen `public/.htaccess`.
Kjør installasjonen fra prosjektroten som brukeren som kjører PHP.

```sh
php install.php
```

Skriptet viser hva det vil gjøre før det leser innloggingen eller gjør
endringer. Trykk **Enter** for å fortsette eller **Ctrl+C** for å avbryte.
Med `php install.php --dry-run` får du bare forklaringen. Ved automatisering
kan `--yes` hoppe over bekreftelsen. Det erstatter ikke innloggingen.

### Første installasjon

Når det ikke finnes en `config.php` eller databaseinnstillinger fra Docker,
spør skriptet om følgende.

| Felt | Eksempel eller standardverdi |
| --- | --- |
| Offentlig adresse | `https://events.example.no` |
| MariaDB-vert | `db` |
| Navn på databasen og appbrukeren | `event_hub` |
| Databasebruker for installasjonen | `root` |
| Passord for installasjonsbrukeren | Skjult inntasting i terminalen |

Installasjonsbrukeren må kunne opprette en database og en bruker, og gi
brukeren alle rettigheter i databasen. Skriptet oppretter databasen hvis
den mangler. Det avbryter hvis databasen allerede har tabeller eller
appbrukeren finnes fra før.

Appbrukeren får `ALL PRIVILEGES` på sin egen database, inkludert rett til å
opprette og endre tabeller. Den får ingen globale
rettigheter. Skriptet genererer et tilfeldig passord og lagrer appens
innstillinger i `config.php` med filmodus `0600`. Installasjonsbrukerens
innlogging lagres ikke. Appbrukeren oppretter tabellene.

Behold `config.php` ved oppdatering. Kjør `php install.php` igjen for å
bruke den lagrede appbrukeren uten å oppgi passord på nytt. Skriptet oppretter manglende
tabeller uten å tømme eksisterende tabeller.

### Webhotell med ferdig opprettet database

Hvis leverandøren styrer databasebrukerne, opprett database og bruker i
kontrollpanelet og gi brukeren full tilgang til sin database. Kopier
[config.example.php](config.example.php) til `config.php` i prosjektroten
og fyll ut verdiene før du kjører `php install.php`. Da hopper skriptet
over veiviseren. Filen ligger utenfor dokumentroten og ignoreres av Git.

På et webhotell uten terminal kan du importere [schema.sql](database/schema.sql)
i kontrollpanelet. Vanlige forespørsler rydder opp i utløpte hendelser.

### Eksempel for vps-stack

Bruk eksisterende Apache, PHP og MariaDB i
[vps-stack](https://github.com/sjefen6/vps-stack). Eksemplet forutsetter at
DNS og sertifikatet dekker `events.example.no`. Bytt ut domenet og
sertifikatnavnet med egne verdier.

```sh
cd ~/vps-stack
git clone https://github.com/sjefen6/event-hub.git www/event-hub
./www/event-hub/install-vps-stack.sh events.example.no
```

Oppgi domenet uten `https://`. Skriptet viser planen og venter på **Enter**
før det leser passordfilen. Du bekrefter bare én gang. **Ctrl+C** avbryter.
For å se planen uten å starte installasjonen, kjør
`./www/event-hub/install-vps-stack.sh --dry-run events.example.no`.

[Installasjonsskriptet](install-vps-stack.sh)
kjører PHP som `www-data` i den eksisterende `apache-php`-containeren. Ved
første installasjon leser det `secrets/db-root-password.txt` på verten og
sender svarene til veiviseren via standard inn. Det oppretter databasen og
brukeren `event_hub` på `db`. Bare appens innlogging lagres i `config.php`.

Legg følgende i
`~/vps-stack/conf/apache/sites-enabled/event-hub.conf` med de vanlige
[Apache-makroene](https://github.com/sjefen6/vps-stack/blob/master/conf/apache/httpd.conf).

```apache
<VirtualHost *:80>
    ServerName events.example.no
    Use HttpsRewrite
    Use VhostLogSplit events.example.no
</VirtualHost>

<VirtualHost *:443>
    ServerName events.example.no
    Use StdDir /var/www/event-hub/public
    Use SslCert example.no
    Use VhostLogSplit events.example.no
</VirtualHost>
```

Last inn Apache-konfigurasjonen på nytt.

```sh
cd ~/vps-stack
./reload.sh
```

Ved oppdatering kan du bruke de samme kommandoene hver gang.

```sh
cd ~/vps-stack
git -C www/event-hub pull --ff-only
./www/event-hub/install-vps-stack.sh
```

Når `config.php` finnes, brukes lagret domene og appbruker. Skriptet leser
da ikke root-passordet. For automatiserte oppgraderinger kan du bruke
`./www/event-hub/install-vps-stack.sh --yes` for å fortsette uten tastetrykk.

Ved oppgradering fra tidligere versjoner fjerner
installasjonsskriptet den gamle MariaDB-jobben `purge_expired_events` hvis
den finnes og er synlig for appbrukeren. Fjern en eventuell tidligere
cron-oppføring for `cleanup.php`.

## Lokal utvikling med Docker

Du trenger Docker med Compose og OpenSSL. Docker setter opp en egen database
og importerer tabellene ved første oppstart med tomt
datavolum. Utviklingsimaget leser miljøvariabler og inneholder ingen lokal
`config.php`. Kjør fra prosjektmappen.

```sh
test -e .env || (umask 077 && printf 'DB_PASSWORD=%s\n' "$(openssl rand -hex 32)" > .env)
docker compose up -d --build --wait
```

PHP og Apache lytter på `127.0.0.1:8091`. MariaDB er bare tilgjengelig i
Compose-nettverket. Forsiden på `/` lenker til GitHub. Første API-kall er vanligvis
å opprette en knapp. Bruk `docker compose down` for å stoppe tjenesten og
beholde dataene.

| Variabel i `.env` | Betydning |
| --- | --- |
| `DB_PASSWORD` | Passordet for applikasjonens databasebruker. Settes ved første oppstart. |
| `PORT` | Lokal port, standard `8091`. |
| `BASE_URL` | Adressen som brukes i lenkene API-et returnerer. Standard er `http://localhost:<PORT>`. |

For å teste på mobil må telefonen nå serveren på lokalnettet. Lag en
`compose.override.yaml` med maskinens LAN-adresse og kjør
`docker compose up -d` på nytt. Filen er utelatt fra Git.

```yaml
services:
  web:
    ports:
      - "192.168.1.10:${PORT:-8091}:80"
    environment:
      BASE_URL: ${BASE_URL:-http://192.168.1.10:${PORT:-8091}}
```

## Opprett en knapp

Lag en tilfeldig bruker-GUID én gang og ta vare på den. Sett `hub` til
domenet ditt eller bruk lokaladressen under. Eksemplet bruker Bash
og Python 3 for å generere en UUID v4. Din egen klient kan gjøre det samme.

```sh
hub=http://localhost:8091
user_guid=$(python3 -c 'import uuid; print(uuid.uuid4())')
api="$hub/api/$user_guid"

curl -fsS "$api/endpoints" \
  -H 'Content-Type: application/json' \
  -d '{"name":"Kaffe","emoji":"☕","background_color":"#FEC78B"}'
```

En vellykket forespørsel gir `201 Created`. Under er et eksempel med
plassholdere i stedet for faktiske nøkler.

```json
{
  "id": "<endpointId>",
  "name": "Kaffe",
  "emoji": "☕",
  "background_color": "#FEC78B",
  "webhook_url": "http://localhost:8091/hook/<hookGuid>",
  "install_url": "http://localhost:8091/app/<hookGuid>/add"
}
```

- `name` har 1–80 tegn. Innledende og avsluttende mellomrom fjernes.
- `emoji` må være én emoji som kan vises av det medfølgende Twemoji-settet.
- `background_color` er en heksadesimal RGB-farge med `#` og seks sifre.

Serveren oppretter brukeren automatisk ved første vellykkede opprettelse.
Den genererer en egen UUID v4 for endepunktet og en annen for webhooken.
En bruker-GUID gir tilgang til alle brukerens endepunkter og hendelser. Bruk
forskjellige bruker-GUID-er for å holde to klienter adskilt.

## Registrer en hendelse

Kall `webhook_url` med en vanlig GET. Hvert kall teller, også gjentatte kall
i samme millisekund. Serveren lagrer mottakstidspunktet i UTC. Et vellykket
kall gir et svar som dette.

```json
{"ok":true,"timestamp":"2026-12-12T12:44:58.321Z"}
```

Åpne `install_url` på telefonen. Velg **Hjem-skjerm** for å legge til et ikon
fra Safari på iPhone eller Chrome på Android. Du kan bytte operativsystem i menyen
øverst. Oppsettet registrerer ingen hendelse.

Under **Hjem-skjerm** bytter siden adresse til knappens startadresse slik at
nettleseren lagrer riktig bokmerke. En oppdatering av siden etter adressebyttet
teller som et trykk. Når du åpner ikonet, registreres én hendelse og nettleseren
viser en kvittering med lokal tid. Du kan laste kvitteringen på nytt uten å
registrere en ny hendelse.

## NFC-brikker

Åpne `install_url` og velg **NFC-brikke** på iPhone eller Android.

- **Lagret brikke** viser brikkene i denne nettleseren. ✅ betyr at brikken er
  ledig. 🔗 betyr at den allerede er koblet til denne hendelsen. ⚠️ betyr at
  brikken har en annen kobling som du kan erstatte. Brikker som er koblet til
  en hendelse i Event Hub, viser emoji og navn på hendelsen.
- Under **Ny brikke** velger du **Kopier registreringslenke**. Skann Event
  Hub-brikken du ønsker å bruke, lim inn lenken på telefonen og lagre.

Registreringslenken er hemmelig og lagres i nettleseren. Neste gang du åpner
brikkelenken, registreres hendelsen og du får en kvittering.

På Android åpnes lenken direkte når telefonen er låst opp. iPhone viser et
varsel som du trykker på for å åpne lenken.

### Klargjør en tom brikke

Følg [veiledningen for å lage en Event Hub-brikke](nfc/README.md).
Hver brikke trenger sin egen UUIDv4. Parameteren `name` gir et navneforslag
ved første skanning. En offentlig lenke for «Rød» kan se slik ut:

`https://events.example.no/tag/28283490-6103-4b33-b4e7-fb188d82b61e?name=R%C3%B8d`

Måladressen er ikke med i brikkelenken.

1. Skann brikken. Velg **Lagre brikke** med eller uten måladresse.
2. Under **Mine NFC-brikker** på forsiden kan du trykke på brikken for å
   endre navn, legge til en lenke eller fjerne lenken ved å tømme feltet.
3. Neste skanning åpner måladressen hvis du har lagt inn en. Ellers åpnes
   redigering. En skanning overskriver aldri navnet du har lagret.

Lagring og redigering registrerer ingen hendelse. Du kan også åpne
`/tag/{uuid}/edit` direkte for å endre en brikke uten å åpne måladressen.

Du kan også bruke andre HTTP- og HTTPS-adresser.
Skriver du en adresse uten protokoll, legger Event Hub til `https://`.
Åpning av brikkelenken har samme effekt som å skanne brikken.

Koblingen lagres i nettleserens `localStorage` på den aktuelle adressen
(protokoll, vert og port). Flere personer kan bruke samme brikke med hver sin
måladresse. På forsiden kan du slette enkeltkoblinger eller bruke
**Kopier koblinger** og **Importer** for å flytte dem mellom nettlesere.
Kopien inneholder hele måladressene, inkludert eventuelle hemmelige nøkler.
Sletting av nettstedsdata fjerner koblingene.

## API

Alle stier i tabellen er relative til `/api/{userGuid}`. Bruk
`Content-Type: application/json` med POST og PATCH.

| Metode | Sti | Resultat |
| --- | --- | --- |
| POST | `/endpoints` | Opprett en knapp med alle tre feltene. |
| GET | `/endpoints` | Hent en liste med knappene og lenkene deres. |
| PATCH | `/endpoints/{endpointId}` | Oppdater ett eller flere felt. Lenkene beholdes. |
| DELETE | `/endpoints/{endpointId}` | Slett knappen og hele historikken permanent. Gir `204`. |
| GET | `/events` | Hent hendelser i stigende ID-rekkefølge. |

Ukjent bruker, knapp eller webhook gir `404`. Ugyldig bruker-GUID og
filter gir `400`. Ugyldige felt gir `422`. API-feil har formen
`{"error":"Feilmelding"}`.

### Hent hendelser

```sh
curl -fsS --get "$api/events" \
  --data-urlencode 'from=2026-12-01T00:00:00+01:00' \
  --data-urlencode 'to=2027-01-01T00:00:00+01:00' \
  --data-urlencode 'limit=100'
```

| Filter | Betydning |
| --- | --- |
| `endpoint_id` | Velg ett endepunkt med ID-en fra opprettelsen. |
| `from` | Fra og med angitt tidspunkt. |
| `to` | Frem til, uten å ta med dette tidspunktet. |
| `after_id` | Kun hendelser med høyere ID. Standard er 0. |
| `limit` | 1–1000 hendelser. Standard er 100. |

Filtrene kan kombineres. Tidspunkt må inneholde dato, klokkeslett med sekunder
og tidssone (`Z` eller avvik som `+01:00`). Svar bruker UTC med millisekunder.

```json
{
  "server_time": "2026-12-12T12:45:00.123Z",
  "events": [
    {
      "id": 1843,
      "endpoint_id": "<endpointId>",
      "timestamp": "2026-12-12T12:44:58.321Z"
    }
  ],
  "next_after_id": 1843,
  "has_more": false
}
```

### Synkroniser uten å miste samtidige treff

1. Start med `after_id=0`.
2. Behandle hendelsene og lagre deretter `next_after_id` hos klienten.
3. Send den lagrede verdien som `after_id` i neste kall. Fortsett straks hvis
   `has_more` er sann. Ellers kan klienten vente til neste synkronisering.

Bruk en egen markør per bruker og filtersett. Ved tomt svar beholdes
`after_id`. En hendelses-ID er et løpenummer per bruker. Serveren låser
brukerraden til registreringen er fullført. Sletting og utløp kan gi hull
i nummerserien, og slettede hendelser sendes ikke som egne varsler.

## Nøkler og lagring

- Ta vare på bruker-GUID-en som et passord. Serveren lagrer en SHA-256-hash.
  Det finnes ingen gjenoppretting. Formatkontrollen avviser blant annet
  nullverdier, enkle repetisjoner og færre enn fem ulike heksadesimale tegn
  utenom versjon og variant. Den kan ikke bevise at nøkkelen er tilfeldig.
- Webhook-GUID-en gir tilgang til å registrere på én knapp og hente dens
  visningsdata. Den gir ikke tilgang til historikken. Endepunktets ID alene
  gir ingen tilgang.
- Hemmeligheter i adresser kan bli liggende i nettleserhistorikk, logger og
  utklippstavler. Tjenesten følger serverens vanlige loggregler.
  Unngå å dele aktive webhook-lenker der en forhåndsvisning kan utløse GET.
- Alle som kan nå tjenesten, kan opprette egne brukere med nye GUID-er.
  Vurder trafikkbegrensning i proxyen hvis tjenesten eksponeres på internett.
- Hendelser utløper etter tre kalendermåneder i UTC og skjules umiddelbart
  i API-et. Sletting av en knapp sletter hendelsene i samme transaksjon.
  Brukere og knapper har ingen automatisk utløpsdato.

### Automatisk opprydding

Ved slutten av et vellykket API- eller webhook-kall sjekker Event Hub om noen
hendelser var utløpt ved siste hele time. I så fall sletter tjenesten opptil
500 av de eldste radene. Neste kall tar resten i tilsvarende porsjoner.
Er tjenesten inaktiv, blir utløpte rader liggende til trafikken tar seg opp.
Dette krever verken cron eller MariaDBs jobbplanlegger.

## Emoji-ikoner

PHP GD skalerer emojien og legger den på valgt bakgrunnsfarge når du
oppretter eller endrer en knapp. Ferdige ikoner lagres i databasen som PNG på
180 × 180 piksler. Eksisterende ikoner beholdes til emoji eller farge endres.

[Twemoji 17.0.3](https://github.com/jdecked/twemoji/tree/v17.0.3) av Twitter
og andre bidragsytere er lisensiert under
[CC BY 4.0](https://creativecommons.org/licenses/by/4.0/).
[Lisensen](assets/LICENSE-TWEMOJI) og PNG-bildene følger med i repoet.
Bildene fra `assets/72x72` ligger i `assets/twemoji.zip` med nye filnavn.
Kun ved oppdatering av ikonsettet trenger du å kjøre
`python3 tools/pack-emoji.py /sti/til/twemoji` fra en lokal kopi av kildekoden.

## Tester

Kjør integrasjonstestene med Docker Compose, OpenSSL og Python 3 på verten.

```sh
./tests/run.sh
```

Testene oppretter et eget Compose-prosjekt på en ledig port og fjerner det
etterpå. De dekker blant annet tilgang, validering, iPhone-rutene, samtidige
webhooks, filtrering, paginering, utløp og sletting.

Med Node.js, Playwright, Chromium og WebKit installert kan du også kjøre
`BROWSER_TESTS=1 ./tests/run.sh`. Dette tester mobiloppsett, brikkekoblinger
og kvitteringer med egne nettleserprofiler og den midlertidige databasen.
