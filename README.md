<img src="public/icon.svg" width="64" height="64" alt="">

# Event Hub

Event Hub stores one timestamp per webhook call. A button can be called from
a script, added to the Home Screen or linked to a tag: an NFC tag or a
QR code.
You manage buttons and fetch the history through the API.

## Installation on shared hosting

Use Apache 2.4 with `mod_dir`, PHP 8.1 or later with `pdo_mysql`, `gd`
(PNG) and `zip`, and a separate MariaDB database. Set the domain's document
root to `public/`. Apache must allow `FallbackResource` in `public/.htaccess`
(`AllowOverride Indexes` or `All`). The application runs at the root of a
domain or subdomain.

Clone the repository or upload `public/`, `src/`, `assets/`, `database/`
and `install.php`. Include the hidden file `public/.htaccess`.
Run the installation from the project root as the user that runs PHP.

```sh
php install.php
```

The script shows what it will do before it reads the credentials or changes
anything. Press **Enter** to continue or **Ctrl+C** to cancel.
`php install.php --dry-run` only prints the explanation. For automation,
`--yes` skips the confirmation. It does not replace the credentials.

### First installation

When there is no `config.php` and no database settings from Docker, the
script asks for the following.

| Field | Example or default |
| --- | --- |
| Public address | `https://events.example.com` |
| MariaDB host | `db` |
| Name of the database and app user | `event_hub` |
| Database user for the installation | `root` |
| Password for the installation user | Hidden input in the terminal |

The installation user must be able to create a database and a user, and
grant the user all privileges on the database. The script creates the
database if it is missing. It stops if the database already has tables or
the app user already exists.

The app user gets `ALL PRIVILEGES` on its own database, including the right
to create and alter tables. It gets no global privileges. The script
generates a random password and saves the app settings in `config.php` with
file mode `0600`. The installation user's credentials are not saved. The app
user creates the tables.

Keep `config.php` when you upgrade. Run `php install.php` again to use the
saved app user without entering a password again. The script creates missing
tables and columns without emptying existing ones.

### Shared hosting with an existing database

If the provider manages the database users, create the database and user in
the control panel and give the user full access to its database. Copy
[config.example.php](config.example.php) to `config.php` in the project root
and fill in the values before you run `php install.php`. The script then
skips the questions. The file is outside the document root and is ignored
by Git.

On shared hosting without a terminal you can import
[schema.sql](database/schema.sql) in the control panel. Ordinary requests
clean up expired events.

### Example for vps-stack

Use the existing Apache, PHP and MariaDB in
[vps-stack](https://github.com/sjefen6/vps-stack). The example assumes that
DNS and the certificate cover `events.example.com`. Replace the domain and
the certificate name with your own.

```sh
cd ~/vps-stack
git clone https://github.com/sjefen6/event-hub.git www/event-hub
./www/event-hub/install-vps-stack.sh events.example.com
```

Give the domain without `https://`. The script shows the plan and waits for
**Enter** before it reads the password file. You confirm only once.
**Ctrl+C** cancels. To see the plan without starting the installation, run
`./www/event-hub/install-vps-stack.sh --dry-run events.example.com`.

[The installation script](install-vps-stack.sh) runs PHP as `www-data` in
the existing `apache-php` container. On first installation it reads
`secrets/db-root-password.txt` on the host and sends the answers to the
installer on standard input. It creates the database and the user
`event_hub` on `db`. Only the app credentials are saved in `config.php`.

Put the following in
`~/vps-stack/conf/apache/sites-enabled/event-hub.conf` with the usual
[Apache macros](https://github.com/sjefen6/vps-stack/blob/master/conf/apache/httpd.conf).

```apache
<VirtualHost *:80>
    ServerName events.example.com
    Use HttpsRewrite
    Use VhostLogSplit events.example.com
</VirtualHost>

<VirtualHost *:443>
    ServerName events.example.com
    Use StdDir /var/www/event-hub/public
    Use SslCert example.com
    Use VhostLogSplit events.example.com
</VirtualHost>
```

Reload the Apache configuration.

```sh
cd ~/vps-stack
./reload.sh
```

To upgrade, use the same commands every time.

```sh
cd ~/vps-stack
git -C www/event-hub pull --ff-only
./www/event-hub/install-vps-stack.sh
```

When `config.php` exists, the saved domain and app user are used. The script
then does not read the root password. For automated upgrades, use
`./www/event-hub/install-vps-stack.sh --yes` to continue without a key press.

## Local development with Docker

You need Docker with Compose and OpenSSL. Docker sets up a separate database
and imports the tables on first start with an empty data volume. The
development image reads environment variables and contains no local
`config.php`. Run from the project folder.

```sh
test -e .env || (umask 077 && printf 'DB_PASSWORD=%s\n' "$(openssl rand -hex 32)" > .env)
docker compose up -d --build --wait
```

After an upgrade that changes the tables, update an existing data volume
with `docker compose exec web php /var/www/install.php`.

PHP and Apache listen on `127.0.0.1:8091`. MariaDB is only reachable inside
the Compose network. The home page at `/` links to GitHub and to the API
reference. The first API call is usually to create a button. Use
`docker compose down` to stop the service and keep the data.

| Variable in `.env` | Meaning |
| --- | --- |
| `DB_PASSWORD` | The password for the application's database user. Set on first start. |
| `PORT` | Local port, default `8091`. |
| `BASE_URL` | The address used in the links the API returns. Default is `http://localhost:<PORT>`. |

To test on a phone, the phone must reach the server on the local network.
Create a `compose.override.yaml` with the machine's LAN address and run
`docker compose up -d` again. The file is ignored by Git.

```yaml
services:
  web:
    ports:
      - "192.168.1.10:${PORT:-8091}:80"
    environment:
      BASE_URL: ${BASE_URL:-http://192.168.1.10:${PORT:-8091}}
```

## Language

The pages and the API error messages are in English. A client that ranks
Norwegian (`nb`, `nn` or `no`) above English in `Accept-Language` gets
Norwegian Bokmål instead. The installers are in English only.

The Norwegian texts are in [src/nb.php](src/nb.php) for the server and
[public/language.js](public/language.js) for the browser, keyed by the
English text.

## Create a button

Generate a random user GUID once and keep it. Set `hub` to your domain or
use the local address below. The example uses Bash and Python 3 to generate
a UUID v4. Your own client can do the same.

```sh
hub=http://localhost:8091
user_guid=$(python3 -c 'import uuid; print(uuid.uuid4())')
api="$hub/api/$user_guid"

curl -fsS "$api/endpoints" \
  -H 'Content-Type: application/json' \
  -d '{"name":"Coffee","emoji":"☕","background_color":"#FEC78B"}'
```

A successful request returns `201 Created`. Below is an example with
placeholders instead of real keys.

```json
{
  "id": "<endpointId>",
  "name": "Coffee",
  "emoji": "☕",
  "background_color": "#FEC78B",
  "toggle": null,
  "state": null,
  "webhook_url": "http://localhost:8091/hook/<hookGuid>",
  "install_url": "http://localhost:8091/app/<hookGuid>/add"
}
```

- `name` has 1–80 characters. Leading and trailing whitespace is removed.
- `emoji` must be a single emoji that the bundled Twemoji set can show.
- `background_color` is a hexadecimal RGB color with `#` and six digits.
- `toggle` is optional. Set it to `"on-off"` or `"start-stop"` to make the
  button a [toggle](#toggles). The default is `null`.

The server creates the user automatically on the first successful creation.
It generates one UUID v4 for the endpoint and another for the webhook.
A user GUID gives access to all of the user's endpoints and events. Use
different user GUIDs to keep two clients apart.

## Record an event

Call `webhook_url` with an ordinary GET. Every call without a key counts,
including repeated calls in the same millisecond. The server stores the time
of receipt in UTC. A successful call returns a response like this.

```json
{"ok":true,"key":"<eventKey>","state":null,"timestamp":"2026-12-12T12:44:58.321Z"}
```

`key` identifies the event on this button. The server generates a UUID v4
unless the client sends its own. `state` is the event's state on a
[toggle](#toggles), and `null` on other buttons.

### Send each event once

Add `?key=<uuid>` with a new UUID v4 for each event. A repeated call with
the same key on the same button records nothing and returns the first
response again, so a client can retry safely after a timeout.

```sh
key=$(python3 -c 'import uuid; print(uuid.uuid4())')
curl -fsS "$webhook_url?key=$key"
```

The same key on another button is a separate event. An invalid key returns
`400`.

### Delete an event

Send DELETE to `webhook_url` with the event's key. The call returns `204`,
also when the event is already deleted. An unknown key returns `404`.

```sh
curl -fsS -X DELETE "$webhook_url?key=$key"
```

A deleted event disappears from the API at once. Its key stays taken until
the event expires: recording with that key again returns `410`, so a late
retry cannot bring the event back. Events recorded before keys were
introduced have no key and cannot be deleted this way.

## Toggles

A button with `toggle` set gives every event a state, `true` or `false`. The
kind of toggle only decides the words on the pages: for `on-off`, true is
“on” and false is “off”. For `start-stop`, true is “started” and false is
“stopped”.

- A plain call to `webhook_url` records the opposite of the button's current
  state. A toggle without a state starts with `true`. This is what the Home
  Screen icon and a tag do.
- Add `?state=true` or `?state=false` to record a given state. The state
  need not differ from the current one. Any other value returns `400`, and
  so does a state on a button that is not a toggle.
- The answer and each event in `/events` carry `state`. It is `null` on a
  button that is not a toggle.

```json
{"ok":true,"key":"<eventKey>","state":true,"timestamp":"2026-12-12T12:44:58.321Z"}
```

The button's current state is the state of its latest event. `GET
/endpoints` returns it as `state`. Read it there rather than working it out
from the events you have fetched: deleting an event moves the state back to
the event before it, and your client is not told. The state is `null` when
the button has no event left, for example after three months without one.

An event's state never changes. To correct one, record a new event with the
right state, or delete the wrong event first.

On the receipt, a toggle shows the state instead of “Recorded”. Next to
**Undo** is a button that records the opposite state, and below them a
smaller one that records the same state once more. After **Undo** the
receipt offers both states.

The setup page at `install_url` has a choice for a toggle: flip the state,
or always record one of the two states. The choice becomes part of the
address, as `?state=`, in the Home Screen icon you add and the tag link you
copy or save. You can therefore have one icon or tag that flips, and others
that always switch on or off.

Changing the kind of toggle keeps the events and their states, so only the
words change. Events recorded while `toggle` is `null` have no state.

## Home Screen

Open `install_url` on the phone. Choose **Home Screen** to add an icon from
Safari on iPhone or Chrome on Android. You can switch operating system in
the menu at the top. The setup records no event.

Under **Home Screen** the page changes its address to the button's start
address, so that the browser saves the right bookmark. Reloading the page
after the address change counts as a tap. When you open the icon, one event
is recorded and the browser shows a receipt with the local time. You can
reload the receipt without recording a new event.

The receipt has two buttons. **Undo** deletes the event, and the receipt
then shows it as deleted. **Repeat** records a new event and opens its
receipt.

## Tags

An Event Hub tag is an NFC tag or a QR code that holds a tag link.
Open `install_url` and choose **Tag** on iPhone or Android.

- **Saved tag** shows the tags in this browser. ✅ means the tag is free.
  🔗 means it is already linked to this event. ⚠️ means the tag has another
  link that you can replace. Tags linked to an event in Event Hub show the
  emoji and name of the event.
- Under **New tag**, choose **Copy event link**. Scan the Event Hub tag you
  want to use, paste the link on the phone and save.

The event link is secret and is stored in the browser. The next time you
open the tag link, the event is recorded and you get a receipt. Choose
**Edit tag** on the receipt to rename the tag or change its link.

On Android the link opens directly when the phone is unlocked. iPhone shows
a notification that you tap to open the link.

### Prepare an empty tag

Follow [the guide to making an NFC tag](nfc/README.md).
Each tag needs its own UUID v4. The `name` parameter suggests a name on the
first scan. A public link for “Red” can look like this:

`https://events.example.com/tag/28283490-6103-4b33-b4e7-fb188d82b61e?name=Red`

The target address is not part of the tag link.

1. Scan the tag. Choose **Save tag** with or without a target address.
2. Under **My tags** on the home page you can tap the tag to rename it,
   add a link, or remove the link by emptying the field.
3. The next scan opens the target address if you have entered one. Otherwise
   it opens the editor. A scan never overwrites the name you have saved.

A button on this Event Hub opens at once, and its receipt has the **Edit
tag** link. Any other address opens after a three-second countdown. During
the countdown you can tap the address to open it at once, or choose **Edit
tag** to stay and change the tag.

Saving and editing record no event. You can also open `/tag/{uuid}/edit`
directly to change a tag without opening the target address.

### QR code instead of an NFC tag

**Show QR code** in the editor and the QR icon under **My tags** open
`/tag/{uuid}/qr`. The page draws the tag link, with its `name` parameter, as
a QR code in the browser. The image has the name above the code, and the
icon, “Event Hub” and the host under it, so that a copy on paper shows
where it belongs. Choose **Download image** for a PNG file or **Print** for
a page with only the image. Scanning the code with the camera opens the tag
link, in the same way as scanning an NFC tag.

Other HTTP and HTTPS addresses work too.
If you enter an address without a scheme, Event Hub adds `https://`.
Opening the tag link has the same effect as scanning the tag.

The link is stored in the browser's `localStorage` for the origin in use
(scheme, host and port). Several people can use the same tag, each with
their own target address. On the home page you can delete single tags or
use **Copy tags** and **Import** to move them between browsers.
The copy contains the full target addresses, including any secret keys.
Clearing the site data removes the tags.

## API

All paths in the table are relative to `/api/{userGuid}`. Use
`Content-Type: application/json` with POST and PATCH.

| Method | Path | Result |
| --- | --- | --- |
| POST | `/endpoints` | Create a button with `name`, `emoji` and `background_color`, and optionally `toggle`. |
| GET | `/endpoints` | List the buttons and their links. |
| PATCH | `/endpoints/{endpointId}` | Update one or more fields. The links are kept. |
| DELETE | `/endpoints/{endpointId}` | Delete the button and its whole history permanently. Returns `204`. |
| GET | `/events` | Fetch events in ascending ID order. |

An unknown user, button or webhook returns `404`. An invalid user GUID or
filter returns `400`. Invalid fields return `422`. API errors have the form
`{"error":"Error message"}`.

[openapi.json](openapi.json) describes the API and the webhook in OpenAPI
3.0, with every field and status code.
[Read it in Swagger UI](https://petstore.swagger.io/?url=https://raw.githubusercontent.com/sjefen6/event-hub/main/openapi.json).
The page is hosted by swagger.io and fetches the file from GitHub. It cannot
call your Event Hub, because the service sends no CORS headers.

### Fetch events

```sh
curl -fsS --get "$api/events" \
  --data-urlencode 'from=2026-12-01T00:00:00+01:00' \
  --data-urlencode 'to=2027-01-01T00:00:00+01:00' \
  --data-urlencode 'limit=100'
```

| Filter | Meaning |
| --- | --- |
| `endpoint_id` | Select one endpoint by the ID from its creation. |
| `from` | From the given time, inclusive. |
| `to` | Up to the given time, exclusive. |
| `after_id` | Only events with a higher ID. Default is 0. |
| `limit` | 1–1000 events. Default is 100. |

The filters can be combined. Timestamps must contain the date, the time with
seconds and a time zone (`Z` or an offset such as `+01:00`). Responses use
UTC with milliseconds. `key` is the event's key from the webhook call, or
`null` for events recorded before keys were introduced. `state` is the
event's state on a [toggle](#toggles), otherwise `null`.

```json
{
  "server_time": "2026-12-12T12:45:00.123Z",
  "events": [
    {
      "id": 1843,
      "endpoint_id": "<endpointId>",
      "key": "<eventKey>",
      "state": null,
      "timestamp": "2026-12-12T12:44:58.321Z"
    }
  ],
  "next_after_id": 1843,
  "has_more": false
}
```

### Synchronize without losing concurrent events

1. Start with `after_id=0`.
2. Process the events, then save `next_after_id` in the client.
3. Send the saved value as `after_id` in the next call. Continue at once if
   `has_more` is true. Otherwise the client can wait until the next
   synchronization.

Use a separate cursor per user and set of filters. An empty response keeps
`after_id`. An event ID is a serial number per user. The server locks the
user row until the event is recorded. Deletion and expiry can leave gaps in
the series, and deleted events are not sent as separate notifications. A
client that has already fetched an event is not told when it is deleted
later. Fetch the period again with `from` and `to` to find out what is left.

## Keys and storage

- Treat the user GUID as a password. The server stores a SHA-256 hash.
  There is no recovery. The format check rejects, among other things, zero
  values, simple repetitions and fewer than five different hexadecimal
  digits outside the version and variant. It cannot prove that the key is
  random.
- The webhook GUID gives access to record on one button and fetch its
  display data. It gives no access to the history. Together with an event
  key it can delete that one event. The receipt address contains both. The
  endpoint ID alone gives no access.
- Secrets in addresses can end up in browser history, logs and clipboards.
  The service follows the server's usual logging rules. Avoid sharing active
  webhook links where a preview can trigger a GET.
- Anyone who can reach the service can create their own users with new
  GUIDs. Consider rate limiting in the proxy if the service is exposed to
  the internet.
- Events expire after three calendar months in UTC and are hidden from the
  API immediately. A deleted event is hidden at once, and its row stays
  until the event expires. Deleting a button deletes its events in the same
  transaction. Users and buttons have no automatic expiry.

### Automatic cleanup

At the end of a successful API or webhook call, Event Hub checks whether any
events had expired by the last full hour. If so, the service deletes up to
500 of the oldest rows. The next call takes the rest in similar batches.
While the service is idle, expired rows stay until traffic picks up.

## Emoji icons

PHP GD scales the emoji and places it on the chosen background color when
you create or change a button. Finished icons are stored in the database as
180 × 180 pixel PNGs. Existing icons are kept until the emoji or color
changes.

[Twemoji 17.0.3](https://github.com/jdecked/twemoji/tree/v17.0.3) by Twitter
and other contributors is licensed under
[CC BY 4.0](https://creativecommons.org/licenses/by/4.0/).
[The license](assets/LICENSE-TWEMOJI) and the PNG images are included in the
repository. The images from `assets/72x72` are in `assets/twemoji.zip` with
new file names. Only when updating the icon set do you need to run
`python3 tools/pack-emoji.py /path/to/twemoji` from a local copy of the
source.

## Tests

Run the integration tests with Docker Compose, OpenSSL and Python 3 on the
host.

```sh
./tests/run.sh
```

The tests create a separate Compose project on a free port and remove it
afterwards. They cover, among other things, access, validation, both
languages, the iPhone routes, concurrent webhooks, filtering, pagination,
expiry and deletion. They compare every API answer with `openapi.json`, and
fail when the file describes an answer that no test receives.

With Node.js, Playwright, Chromium and WebKit installed you can also run
`BROWSER_TESTS=1 ./tests/run.sh`. This tests the mobile setup, tag links and
receipts with separate browser profiles and the temporary database.
