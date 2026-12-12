<img src="assets/icon.svg" width="64" height="64" alt="">

# Event Hub

Event Hub lagrer ett tidsstempel per webhook-kall. En knapp kan brukes fra et
skript eller legges på Hjem-skjermen på iPhone. Administrasjon og historikk er
kun tilgjengelig via API-et.

## Start lokalt

Du trenger Docker med Compose og OpenSSL. Kjør fra prosjektmappen.

```sh
test -e .env || (umask 077 && printf 'DB_PASSWORD=%s\n' "$(openssl rand -hex 32)" > .env)
docker compose up -d --build --wait
```

PHP og Apache lytter på `127.0.0.1:8091`. MariaDB er bare tilgjengelig i
Compose-nettverket. Det finnes ingen forside på `/`. Første kall er vanligvis
å opprette en knapp. Bruk `docker compose down` for å stoppe tjenesten og
beholde dataene.

| Variabel i `.env` | Betydning |
| --- | --- |
| `DB_PASSWORD` | Passordet for applikasjonens databasebruker. Settes ved første oppstart. |
| `PORT` | Lokal port, standard `8091`. |
| `BASE_URL` | Adressen som brukes i lenkene API-et returnerer. Standard er `http://localhost:<PORT>`. |

For bruk på iPhone må telefonen nå serveren. Sett for eksempel
`BASE_URL=https://hub.example.org`, legg en HTTPS-proxy foran den lokale
porten på verten og kjør `docker compose up -d`. Videresend forespørsler fra
roten av domenet uten å mellomlagre svar. Unngå å logge URL-er i proxyen.

## Opprett en knapp

Lag en tilfeldig bruker-GUID én gang og ta vare på den. Eksemplet bruker Bash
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
- `emoji` må være én emoji som kan vises av den installerte ikonfonten.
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

Åpne `install_url` i Safari for å legge knappen på iPhone. Velg **Del**,
**Legg til på Hjem-skjerm**, slå av **Åpne som nettapp** hvis valget vises,
og trykk **Legg til**. Oppsettet viser ikonet uten å registrere en hendelse.

For at Safari skal lagre riktig bokmerke, bytter oppsettssiden adressen til
knappens startadresse. Hvis du laster siden på nytt etter adressebyttet, teller
det som et trykk. Når du åpner ikonet, registreres hendelsen og Safari sendes
videre til en kvittering med lokal tid. Kvitteringen kan lastes på nytt uten
å registrere noe. Legg til ikonet på nytt hvis iOS viser et gammelt navn eller
ikon etter en endring.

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
  utklippstavler. Apache-oppsettet utelater URL-er i tilgangsloggen.
  Unngå å dele aktive webhook-lenker der en forhåndsvisning kan utløse GET.
- Alle som kan nå tjenesten, kan opprette egne brukere med nye GUID-er.
  Vurder trafikkbegrensning i proxyen hvis tjenesten eksponeres på internett.
- Hendelser utløper etter tre kalendermåneder i UTC. API-et filtrerer dem
  bort ved utløp. MariaDB-jobben `purge_expired_events` sletter utløpte
  rader hvert minutt. Sletting av en knapp sletter hendelsene i samme
  transaksjon. Brukere og knapper har ingen automatisk utløpsdato.

## Drift og tester

MariaDB importerer [skjemaet](database/schema.sql) ved opprettelse av et tomt
datavolum. Ved bruk av egen MariaDB må hendelsesplanleggeren være aktivert
(`event_scheduler=ON`). PHP bruker PDO MySQL. For å lage PNG-ikoner kjører
PHP et lite Python-program med Pillow, libraqm og Noto Color Emoji når
knappen opprettes eller skifter utseende. Docker-imaget inneholder disse
avhengighetene.

Kjør integrasjonstestene med Docker Compose, OpenSSL og Python 3 på verten.

```sh
./tests/run.sh
```

Testene oppretter et eget Compose-prosjekt på en ledig port og fjerner det
etterpå. De dekker blant annet tilgang, validering, iPhone-rutene, samtidige
webhooks, filtrering, paginering, utløp og sletting.
