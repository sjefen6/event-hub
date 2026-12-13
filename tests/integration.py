"""Run with tests/run.sh against an isolated Compose project."""
import concurrent.futures
import http.client
import json
import re
import struct
import subprocess
import sys
import uuid
from pathlib import Path
from urllib.parse import urlencode, urlsplit

ADDRESS = sys.argv[1]
SPEC = json.loads((Path(__file__).resolve().parents[1] / "openapi.json").read_text(encoding="utf-8"))
FORMATS = {"uuid": r"[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}", "date-time": r"\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}Z"}
# The answers in openapi.json that the tests have received, as (path, method, status).
described = set()


def fits(schema, value):
    """Whether a value fits a schema in openapi.json. Knows the keywords that the answers there use."""
    if "$ref" in schema:
        return fits(SPEC["components"]["schemas"][schema["$ref"].rsplit("/", 1)[1]], value)
    if value is None:
        return schema.get("nullable", False)
    if "enum" in schema and value not in schema["enum"]:
        return False
    kind = schema["type"]
    if kind == "object":
        return (isinstance(value, dict) and set(schema["required"]) <= set(value) <= set(schema["properties"])
                and all(fits(schema["properties"][name], item) for name, item in value.items()))
    if kind == "array":
        return isinstance(value, list) and all(fits(schema["items"], item) for item in value)
    if kind == "integer":
        return type(value) is int and value >= schema.get("minimum", value)
    if kind == "boolean":
        return type(value) is bool
    pattern = schema.get("pattern") or FORMATS.get(schema.get("format"), ".*")
    return isinstance(value, str) and re.fullmatch(pattern, value, re.S) is not None


def check_described(method, path, status, answer):
    """Fail when openapi.json does not describe this answer from the API."""
    route = urlsplit(path).path
    for template, operations in SPEC["paths"].items():
        if re.fullmatch(re.sub(r"\{\w+\}", "[^/]+", template), route):
            break
    else:
        return
    method, status = method.lower(), str(status)
    if method not in operations:
        assert status == "405", (method, path, status)
        return
    responses = operations[method]["responses"]
    assert status in responses, ("not in openapi.json", method, template, status)
    response = responses[status]
    if "$ref" in response:
        response = SPEC["components"]["responses"][response["$ref"].rsplit("/", 1)[1]]
    if "content" in response:
        assert fits(response["content"]["application/json"]["schema"], answer), (method, template, status, answer)
    else:
        assert answer is None, (method, template, status, answer)
    described.add((template, method, status))


def request(path, method="GET", body=None, status=200, language=None):
    connection = http.client.HTTPConnection(ADDRESS, timeout=15)
    headers = {"Accept-Language": language} if language else {}
    if body is not None:
        body = json.dumps(body)
        headers["Content-Type"] = "application/json"
    connection.request(method, path, body, headers)
    response = connection.getresponse()
    raw = response.read()
    connection.close()
    assert response.status == status, (method, path, response.status, raw[:400])
    # Apache itself may return a 404 for missing PHP files outside the app routes.
    if path.startswith(("/api/", "/app/", "/hook/")):
        assert "no-store" in response.getheader("Cache-Control", "")
        assert "Accept-Language" in response.getheader("Vary", "")
    if path.startswith(("/api/", "/hook/")):
        check_described(method, path, status, json.loads(raw) if raw else None)
    if status == 303:
        return response.getheader("Location")
    if not raw:
        return None
    mime = response.getheader("Content-Type")
    if "json" in mime:
        return json.loads(raw)
    return raw if mime == "image/png" else raw.decode()


def sql(statement):
    return subprocess.check_output([
        "docker", "compose", "exec", "-T", "db", "sh", "-c",
        'exec mariadb -BN -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"',
    ], input=statement, text=True).strip()


def events(**filters):
    return request(api + "/events?" + urlencode(filters))


owner = str(uuid.uuid4())
api = "/api/" + owner
other = "/api/" + str(uuid.uuid4())
endpoints = api + "/endpoints"
coffee = {"name": "Kaffe", "emoji": "☕", "background_color": "#fec78b"}

home = request("/")
assert "<h1>Event Hub</h1>" in home
assert 'href="https://github.com/sjefen6/event-hub"' in home
reference = "https://petstore.swagger.io/?url=https://raw.githubusercontent.com/sjefen6/event-hub/main/openapi.json"
assert f'<a href="{reference}">API reference <svg' in home
assert f'<a href="{reference}">API-referanse <svg' in request("/", language="nb")
assert "/hook/" not in home and "/api/" not in home
assert "My tags" in home and 'src="/tags.js"' in home
request("/", "HEAD")
request("/", "POST", status=405)
request("/unknown", status=404)
print("OK: public homepage with links to GitHub and the API reference")

norwegian = "nb-NO,nb;q=0.9,en;q=0.8"
for accepted in [None, "", "*", "de", "en-GB,en;q=0.9,nb;q=0.8", "nb;q=0,en", "nb;q=0.5,en;q=0.7", "nbx,english,en"]:
    page = request("/", language=accepted)
    assert '<html lang="en">' in page and "My tags" in page, accepted
for accepted in [norwegian, "nb", "NO", "nn-NO", "sv,no;q=0.5", "nb,en", " nb-NO ; q=0.8 , en ; q=0.7"]:
    page = request("/", language=accepted)
    assert '<html lang="nb">' in page and "Mine merker" in page, accepted
assert request("/unknown", status=404) == {"error": "Not found."}
assert request("/unknown", status=404, language=norwegian) == {"error": "Ikke funnet."}
print("OK: English by default, Norwegian when the client prefers it")

tag_id = str(uuid.uuid4())
tag_path = "/tag/" + tag_id
tag = request(tag_path + "?url=https://example.org")
nfc_guide = 'href="https://github.com/sjefen6/event-hub/blob/main/nfc/README.md"'
assert nfc_guide in tag
assert nfc_guide.replace(".md", ".nb.md") in request(tag_path, language=norwegian)
assert f'data-tag="{tag_id}"' in tag and "example.org" not in tag
assert 'data-edit' not in tag
assert 'Sending you on to <a id="destination"></a> in <span id="countdown"></span>.' in tag
assert 'Sender deg videre til <a id="destination"></a> om <span id="countdown"></span>.' in request(tag_path, language=norwegian)
assert f'<a id="edit" href="/tag/{tag_id}/edit">Edit tag</a>' in tag
assert 'data-edit' in request(tag_path + "/edit")
assert f'data-tag="{tag_id}"' in request("/tag/" + tag_id.upper() + "/")
request(tag_path, "HEAD")
request(tag_path, "POST", status=405)
for invalid in ["", "1", "kaffemaskin", "%3Cscript%3E", str(uuid.UUID(int=0)), str(uuid.uuid1()),
                tag_id.replace("-", ""), tag_id[:19] + "7" + tag_id[20:]]:
    message = request("/tag/" + invalid, status=400)
    assert "<h1>Invalid</h1>" in message and "<p>" not in message and "tags.js" not in message
request("/tag/1/edit", status=400)
request("/tag/a/b", status=404)
code = request(tag_path + "/qr?name=Red")
assert f'<div id="code" data-tag="{tag_id}" hidden>' in code and '<canvas id="qr"' in code
assert "<title>QR code · Event Hub</title>" in code and 'id="pair"' not in code and "Red" not in code
assert "<title>QR-kode · Event Hub</title>" in request(tag_path + "/qr", language=norwegian)
assert f'data-tag="{tag_id}"' in request("/tag/" + tag_id.upper() + "/qr/")
assert 'id="code"' not in tag and 'id="code-link"' in tag
request(tag_path + "/qr", "POST", status=405)
request("/tag/1/qr", status=400)
request(tag_path + "/qr/edit", status=404)
assert "export function qrCode" in request("/qr.js")
assert "localStorage" in request("/tag-tools.js")
request("/tags.js")
assert "Merkelenken er kopiert." in request("/language.js") and "{count} sekunder" in request("/language.js")
request("/tags.css")
print("OK: NFC setup route, tag IDs, HTTP methods and local assets")

for private in ["config.php", "install.php", "database/schema.sql", "assets/twemoji.zip"]:
    request("/" + private, status=404)
print("OK: installer, settings and source assets outside document root")

for bad in ["null", "00000000-0000-0000-0000-000000000000", "00000000-0000-4000-8000-000000000001",
            "11111111-1111-4111-8111-111111111111", str(uuid.uuid1())]:
    request("/api/" + bad + "/endpoints", "POST", coffee, 400)
for bad in [{"name": "  "}, {"emoji": "AB"}, {"emoji": "☕☕"}, {"emoji": "2"},
            {"emoji": None}, {"background_color": "red"}, {"id": "123"},
            {"toggle": True}, {"toggle": "yes"}, {"toggle": "on_off"}, {"toggle": 1}]:
    request(endpoints, "POST", coffee | bad, 422)
assert request(endpoints, "POST", coffee | {"emoji": "AB"}, 422) == {"error": "Choose a single emoji."}
assert request(endpoints, "POST", coffee | {"emoji": "AB"}, 422, norwegian) == {"error": "Velg én emoji."}
request(endpoints, status=404)
assert sql("SELECT COUNT(*) FROM users") == "0"
print("OK: GUID and payload validation, no account on failure")

first = request(endpoints, "POST", coffee, 201)
second = request(endpoints, "POST", coffee | {"name": "Tur", "emoji": "🐕"}, 201)
foreign = request(other + "/endpoints", "POST", coffee, 201)
hook = urlsplit(first["webhook_url"]).path
second_hook = urlsplit(second["webhook_url"]).path
setup = urlsplit(first["install_url"]).path
app = setup.removesuffix("/add")
key = hook.split("/")[-1]
assert first["webhook_url"] == "http://test.local" + hook
assert len({key, first["id"], owner}) == 3
assert uuid.UUID(key).version == uuid.UUID(first["id"]).version == 4
assert first["background_color"] == "#FEC78B"
assert sorted(request("/api/" + owner.upper() + "/endpoints"), key=lambda e: e["name"]) == [first, second]
assert request(other + "/endpoints") == [foreign]
for invalid in [first["id"], key]:
    request("/api/" + invalid + "/events", status=404)
    request("/api/" + invalid + "/endpoints", status=404)
for invalid in [owner, first["id"]]:
    request("/hook/" + invalid, status=404)
for method in ["PATCH", "DELETE"]:
    request(other + "/endpoints/" + first["id"], method, coffee, 404)
request(hook, "HEAD", status=405)
request(hook, "POST", status=405)
print("OK: owner isolation, separate webhook key and HTTP methods")

html = request(setup)
assert "Add to Home Screen" in html and owner not in html
assert 'data-app="' + app + '"' in html and 'shortcuts://' not in html
assert 'id="android"' in html and 'id="link-tag"' in html
assert nfc_guide in html
assert "Legg til på Hjem-skjerm" in request(setup, language=norwegian)
request("/setup.css")
request("/setup.js")
assert request(app + "/info") == {"name": first["name"], "emoji": first["emoji"]}
manifest = request(app + "/manifest.webmanifest")
assert manifest["start_url"] == app and manifest["display"] == "browser"
png = request(manifest["icons"][0]["src"])
assert png.startswith(b"\x89PNG") and struct.unpack(">II", png[16:24]) == (180, 180)
assert events()["events"] == []
receipt = request(app, status=303)
assert receipt.startswith(app + "/done?key=")
assert "✓ Recorded" in request(receipt)
assert "✓ Registrert" in request(receipt, language=norwegian)
request(receipt)
assert len(events()["events"]) == 1
url = endpoints + "/" + first["id"]
edited = request(url, "PATCH", {"name": "<Tur>", "emoji": "👩🏽‍💻"})
assert edited["webhook_url"] == first["webhook_url"]
assert request(app + "/icon.png") != png
assert "&lt;Tur&gt;" in request(setup)
assert request(url, "PATCH", {"emoji": "🇳🇴"})["emoji"] == "🇳🇴"
assert request(url, "PATCH", {"emoji": "1️⃣"})["emoji"] == "1️⃣"
assert request(url, "PATCH", {"emoji": "☕️"})["emoji"] == "☕️"
assert request(app + "/icon.png") == png
request(url, "PATCH", {"emoji": "☕", "background_color": "#00FF00"})
assert request(app + "/icon.png") != png
print("OK: iOS setup, icon, manifest, single event, reload, edits and escaping")

request(url, "PATCH", {}, 422)
for method, target in [("POST", endpoints), ("PATCH", url)]:
    assert request(target, method, status=415) == {"error": "Use application/json."}
    assert request(target, method, {"name": "x" * 4096}, 413) == {"error": "The request is too large."}
for method, target in [("GET", ""), ("PATCH", "/" + first["id"]), ("DELETE", "/" + first["id"])]:
    request("/api/null/endpoints" + target, method, status=400)
print("OK: empty changes, missing content type, large bodies and invalid user keys")

for path in [hook, hook, second_hook]:
    result = request(path)
    assert result["ok"] and result["timestamp"].endswith("Z")
assert not request(other + "/events")["events"]
assert not request(other + "/events?endpoint_id=" + first["id"])["events"]
page = events(limit=2)
assert page["has_more"] and page["next_after_id"] == 2 and page["server_time"].endswith("Z")
page = events(limit=2, after_id=2)
assert not page["has_more"] and page["next_after_id"] == 4
assert events(after_id=4)["next_after_id"] == 4
assert len(events(endpoint_id=first["id"])["events"]) == 3
stamp = result["timestamp"]
assert events(**{"from": stamp})["events"][-1]["id"] == 4
assert not events(to=stamp, endpoint_id=second["id"])["events"]
for bad in ["limit=1001", "after_id=-1", "from=2026-02-30T00:00:00Z",
            "from=2026-12-24", "to[]=today", "endpoint_id=abc", "wrong=1"]:
    request(api + "/events?" + bad, status=400)
assert request(api + "/events?endpoint_id=abc", status=400) == {"error": "Invalid endpoint_id."}
assert request(api + "/events?limit=0", status=400, language=norwegian) == {"error": "Ugyldig limit."}
print("OK: filtering, time boundaries and pagination")

with concurrent.futures.ThreadPoolExecutor(max_workers=12) as pool:
    futures = [pool.submit(request, path) for path in [hook, second_hook] * 60]
    for future in futures:
        assert future.result()["ok"]
all_events = events(limit=1000)["events"]
assert [row["id"] for row in all_events] == list(range(1, 125))
assert events()["has_more"] and len(events()["events"]) == 100
print("OK: 120 concurrent calls across two endpoints, consecutive IDs")

assert sql("SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA = DATABASE()") == "0"
sql("UPDATE events SET recorded_at = UTC_TIMESTAMP(3) - INTERVAL 4 MONTH WHERE id=4")
assert len(events(endpoint_id=second["id"])["events"]) == 60
assert sql("SELECT COUNT(*) FROM events WHERE id=4") == "0"
request(url, "DELETE", status=204)
request(hook, status=404)
request(setup, status=404)
assert not events(endpoint_id=first["id"])["events"]
assert sql("SELECT COUNT(*) FROM events WHERE endpoint_id='" + first["id"] + "'") == "0"
assert request(endpoints) == [second]
request(second_hook)
assert events(after_id=124)["next_after_id"] == 125
print("OK: expiration, cascading delete and cursor continuity")

# A single request can clear at most one batch, even after extended inactivity.
sql("""INSERT INTO events (user_id, id, endpoint_id, recorded_at)
       SELECT user_id, 1000 + seq, endpoint_id, UTC_TIMESTAMP() - INTERVAL 4 MONTH
       FROM events CROSS JOIN seq_1_to_501 WHERE id = 125""")
expired = "SELECT COUNT(*) FROM events WHERE expires_at <= UTC_TIMESTAMP(3)"
request("/hook/" + str(uuid.uuid4()), status=404)
assert sql(expired) == "501"
assert len(events()["events"]) == 61
assert sql(expired) == "1"
request(second_hook)
assert sql(expired) == "0"
assert events(after_id=125)["next_after_id"] == 126
print("OK: bounded cleanup on reads and webhooks, expired rows never returned")

second_app = urlsplit(second["install_url"]).path.removesuffix("/add")
receipt = request(second_app + "?tag=" + tag_id.upper(), status=303)
assert receipt.endswith("&tag=" + tag_id)
assert f'href="/tag/{tag_id}/edit">Edit tag<' in request(receipt)
assert f'href="/tag/{tag_id}/edit">Rediger merke<' in request(receipt, language=norwegian)
plain = receipt.removesuffix("&tag=" + tag_id)
for ignored in ["", "&tag=1", "&tag[]=" + tag_id, "&tag=" + str(uuid.uuid1()), "&tag=%22%3E%3Cscript%3E"]:
    assert "/tag/" not in request(plain + ignored)
assert "tag" not in request(second_app + "?tag=1", status=303)
assert set(request(second_hook + "?tag=" + tag_id)) == {"ok", "key", "state", "timestamp"}
assert events(after_id=126)["next_after_id"] == 129
print("OK: receipts link back to the scanned tag and ignore invalid tag IDs")

key = str(uuid.uuid4())
recorded = request(second_hook + "?key=" + key.upper())
assert recorded == {"ok": True, "key": key, "state": None, "timestamp": recorded["timestamp"]}
assert request(second_hook + "?key=" + key) == recorded
generated = request(second_hook)["key"]
assert uuid.UUID(generated).version == 4 and generated != key
assert [(row["id"], row["key"]) for row in events(after_id=129)["events"]] == [(130, key), (131, generated)]
for bad in ["key=1", "key=", "key[]=" + key, "key=" + str(uuid.uuid1())]:
    assert request(second_hook + "?" + bad, status=400) == {"error": "Invalid key."}
foreign_hook = urlsplit(foreign["webhook_url"]).path
assert request(foreign_hook + "?key=" + key)["key"] == key
assert [row["key"] for row in request(other + "/events")["events"]] == [key]
assert events(after_id=129)["next_after_id"] == 131
print("OK: an event key makes repeated webhook calls count once per button")

request(second_hook, "DELETE", status=400)
request(second_hook + "?key=" + str(uuid.uuid4()), "DELETE", status=404)
request(foreign_hook + "?key=" + generated, "DELETE", status=404)
request("/hook/" + str(uuid.uuid4()) + "?key=" + key, "DELETE", status=404)
for _ in range(2):
    assert request(second_hook + "?key=" + key.upper(), "DELETE", status=204) is None
assert [row["key"] for row in events(after_id=129)["events"]] == [generated]
assert request(second_hook + "?key=" + key, status=410) == {"error": "The event has been deleted."}
assert request(second_hook + "?key=" + key, status=410, language=norwegian) == {"error": "Hendelsen er slettet."}
assert events(after_id=129)["next_after_id"] == 131
assert len(request(other + "/events")["events"]) == 1
assert sql("SELECT COUNT(*), COUNT(deleted_at) FROM events WHERE event_key='" + key + "'") == "2\t1"
print("OK: deleting by key hides the event, keeps the key taken and leaves other buttons alone")

receipt = request(second_app, status=303)
key = receipt.removeprefix(second_app + "/done?key=")
assert uuid.UUID(key).version == 4
page = request(receipt)
assert "✓ Recorded" in page and "✕" not in page
assert f'action="{second_app}/undo?key={key}"' in page and f'href="{second_app}">Repeat<' in page
page = request(receipt + "&tag=" + tag_id)
assert f'action="{second_app}/undo?key={key}&amp;tag={tag_id}"' in page and f'href="{second_app}?tag={tag_id}"' in page
request(second_app + "/undo?key=" + key, status=405)
request(receipt, "POST", status=405)
request(second_app + "/undo", "POST", status=400)
assert "Receipt not found." in request(second_app + "/undo?key=" + str(uuid.uuid4()), "POST", status=404)
assert "Fant ikke kvitteringen." in request(second_app + "/done?key=" + str(uuid.uuid4()), status=404, language=norwegian)
assert "Button not found." in request("/app/" + str(uuid.uuid4()) + "/done?key=" + key, status=404)
request(second_app + "/done", status=400)
request(second_app + "/done?t=2026-12-12T12:44:58.321Z", status=400)
assert events(after_id=131)["events"][0]["key"] == key
for _ in range(2):
    assert request(second_app + "/undo?key=" + key + "&tag=" + tag_id, "POST", status=303) == receipt + "&tag=" + tag_id
page = request(receipt)
assert "✕ Deleted" in page and "✓" not in page and "/undo" not in page
assert f'href="{second_app}">Record again<' in page
assert "✕ Slettet" in request(receipt, language=norwegian) and "Registrer på nytt" in request(receipt, language=norwegian)
assert not events(after_id=131)["events"]
request(second_hook + "?key=" + key, status=410)
print("OK: receipts found by key, undo through POST and redirect, deleted receipts")

racing = str(uuid.uuid4())
with concurrent.futures.ThreadPoolExecutor(max_workers=12) as pool:
    futures = [pool.submit(request, second_hook + "?key=" + racing) for _ in range(24)]
    assert len({future.result()["timestamp"] for future in futures}) == 1
assert sql("SELECT COUNT(*) FROM events WHERE event_key='" + racing + "'") == "1"
print("OK: 24 concurrent calls with one key record one event")

switch_api = "/api/" + str(uuid.uuid4())
switches = switch_api + "/endpoints"
assert request(switches, "POST", coffee | {"toggle": "yes"}, 422) == {"error": "toggle must be on-off, start-stop or null."}
assert second["toggle"] is None and second["state"] is None
lamp = request(switches, "POST", coffee | {"name": "Lampe", "toggle": "on-off"}, 201)
assert lamp["toggle"] == "on-off" and lamp["state"] is None
lamp_url = switches + "/" + lamp["id"]
lamp_hook = urlsplit(lamp["webhook_url"]).path
lamp_app = urlsplit(lamp["install_url"]).path.removesuffix("/add")


def lamp_state():
    return request(switches)[0]["state"]


def lamp_states():
    return [row["state"] for row in request(switch_api + "/events?limit=1000")["events"]]


assert [request(lamp_hook)["state"] for _ in range(3)] == [True, False, True]
assert request(lamp_hook + "?state=true")["state"] is True
assert lamp_states() == [True, False, True, True] and lamp_state() is True
for bad in ["state=on", "state=", "state=TRUE", "state=1", "state[]=true"]:
    assert request(lamp_hook + "?" + bad, status=400) == {"error": "Invalid state."}
assert request(second_hook + "?state=true", status=400, language=norwegian) == {"error": "Ugyldig state."}
key = str(uuid.uuid4())
answer = request(lamp_hook + "?state=false&key=" + key)
assert answer["state"] is False and request(lamp_hook + "?state=true&key=" + key) == answer
assert lamp_state() is False
request(lamp_hook + "?key=" + key, "DELETE", status=204)
assert lamp_state() is True and lamp_states() == [True, False, True, True]
with concurrent.futures.ThreadPoolExecutor(max_workers=12) as pool:
    for future in [pool.submit(request, lamp_hook) for _ in range(24)]:
        future.result()
assert lamp_states()[4:] == [False, True] * 12 and lamp_state() is True
print("OK: toggle states flip, can be set, survive retries, fall back on deletion and alternate under load")

receipt = request(lamp_app, status=303)
page = request(receipt)
assert "✓ Switched off" in page and "Recorded" not in page and "/undo?key=" in page
assert f'<a href="{lamp_app}?state=true">Switch on</a>' in page and ">Switch off<" not in page
assert f'<a class="same" href="{lamp_app}?state=false">Switch off once more</a>' in page
page = request(receipt + "&tag=" + tag_id)
assert f'href="{lamp_app}?state=true&amp;tag={tag_id}"' in page and f'href="{lamp_app}?state=false&amp;tag={tag_id}"' in page
page = request(receipt, language=norwegian)
assert "✓ Slått av" in page and ">Slå på<" in page and ">Slå av en gang til<" in page
page = request(lamp_app + "/add")
assert '<button data-state="" aria-pressed="true">Toggle</button>' in page
assert '<button data-state="true" aria-pressed="false">Switch on</button>' in page
assert '<button data-state="false" aria-pressed="false">Switch off</button>' in page
assert ">Veksle<" in request(lamp_app + "/add", language=norwegian)
assert "data-state" not in request(second_app + "/add")
assert request(lamp_app + "/manifest.webmanifest")["start_url"] == lamp_app
assert request(lamp_app + "/manifest.webmanifest?state=false")["start_url"] == lamp_app + "?state=false"
request(lamp_app + "/manifest.webmanifest?state=off", status=400)
assert request(second_app + "/manifest.webmanifest?state=true")["start_url"] == second_app
again = request(lamp_app + "?state=false&tag=" + tag_id, status=303)
assert again != receipt + "&tag=" + tag_id and again.endswith("&tag=" + tag_id)
assert "✓ Switched off" in request(again) and lamp_states()[-2:] == [False, False]
request(lamp_app + "?state=off", status=400)
request(lamp_app + "/undo?key=" + again.split("key=")[1].split("&")[0], "POST", status=303)
page = request(again)
assert "✕ Deleted" in page and 'class="same"' not in page and "/undo" not in page
assert page.index(">Switch off</a>") < page.index(">Switch on</a>")
assert lamp_state() is False and lamp_states()[-2:] == [True, False]
print("OK: toggle receipts and setup name the state and offer the opposite, the same and both after undo")

timer = request(lamp_url, "PATCH", {"toggle": "start-stop"})
assert timer["toggle"] == "start-stop" and timer["state"] is False
assert [request(lamp_hook)["state"] for _ in range(2)] == [True, False]
receipt = request(lamp_app + "?state=true", status=303)
page = request(receipt)
assert "✓ Started" in page and f'<a href="{lamp_app}?state=false">Stop</a>' in page and ">Start once more<" in page
page = request(receipt, language=norwegian)
assert "✓ Startet" in page and ">Stopp<" in page and ">Start en gang til<" in page
assert lamp_state() is True
page = request(lamp_app + "/add")
assert '<button data-state="true" aria-pressed="false">Start</button>' in page and ">Stop<" in page
plain = request(lamp_url, "PATCH", {"toggle": None})
assert plain["toggle"] is None and plain["state"] is None
assert request(lamp_hook)["state"] is None
request(lamp_hook + "?state=true", status=400)
page = request(receipt)
assert "✓ Recorded" in page and f'<a href="{lamp_app}">Repeat</a>' in page and "state=" not in page
assert request(lamp_url, "PATCH", {"toggle": "on-off"})["state"] is None
assert request(lamp_hook)["state"] is True
print("OK: start-stop toggles, changing the kind and turning the toggle off")

documented = {(path, method, status) for path, operations in SPEC["paths"].items()
              for method, operation in operations.items() if method != "parameters"
              for status in operation["responses"]}
assert described == documented, sorted(documented - described)
print("OK: the API answers match openapi.json, and every answer described there occurs")
