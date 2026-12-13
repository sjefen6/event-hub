<?php
declare(strict_types=1);

require __DIR__ . '/../src/config.php';
require __DIR__ . '/../src/language.php';
require __DIR__ . '/../src/input.php';
require __DIR__ . '/../src/Store.php';
require __DIR__ . '/../src/pages.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('Vary: Accept-Language');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; connect-src 'self'; manifest-src 'self'; base-uri 'none'; frame-ancestors 'none'");

function jsonResponse(mixed $value, int $status = 200, string $type = 'application/json'): never
{
    http_response_code($status);
    header("Content-Type: $type; charset=utf-8");
    echo json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    exit;
}

function allow(string ...$methods): void
{
    if (!in_array($_SERVER['REQUEST_METHOD'], $methods, true)) {
        header('Allow: ' . implode(', ', $methods));
        throw new HttpError(405, t('Method not allowed.'));
    }
}

// The address ending that records the given state, or nothing for a plain tap.
function stateQuery(?bool $state, ?string $tag = null): string
{
    $query = http_build_query(['state' => $state === null ? null : var_export($state, true), 'tag' => $tag]);
    return $query === '' ? '' : "?$query";
}

function describeEndpoint(array $row): array
{
    $base = config()['base_url'];
    $hook = $row['hook_guid'];
    return [
        'id' => $row['id'],
        'name' => $row['name'],
        'emoji' => $row['emoji'],
        'background_color' => $row['background_color'],
        'toggle' => $row['toggle'],
        'state' => $row['toggle'] === null ? null : stateValue($row['state']),
        'webhook_url' => "$base/hook/$hook",
        'install_url' => "$base/app/$hook/add",
    ];
}

function api(string $guid, string $collection, ?string $id): never
{
    $hash = userHash($guid);
    $store = new Store();
    if ($collection === 'events' && $id === null) {
        allow('GET');
        jsonResponse($store->events($store->owner($hash), eventFilters($_GET)));
    }
    if ($collection !== 'endpoints') {
        throw new HttpError(404, t('Not found.'));
    }
    if ($id === null) {
        allow('GET', 'POST');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            jsonResponse(describeEndpoint($store->create($hash, endpointInput(false))), 201);
        }
        jsonResponse(array_map('describeEndpoint', $store->endpoints($store->owner($hash))));
    }
    if (!validUuid($id)) {
        throw new HttpError(404, t('Not found.'));
    }
    allow('PATCH', 'DELETE');
    $owner = $store->owner($hash);
    if ($_SERVER['REQUEST_METHOD'] === 'PATCH') {
        jsonResponse(describeEndpoint($store->update($owner, strtolower($id), endpointInput(true))));
    }
    $store->delete($owner, strtolower($id));
    http_response_code(204);
    exit;
}

function webhook(string $hook, bool $app, ?string $page): never
{
    if (!validUuid($hook)) {
        throw new HttpError(404, t('Not found.'));
    }
    $hook = strtolower($hook);
    if (!$app) {
        allow('GET', 'DELETE');
        $store = new Store();
        if ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
            if (!$store->remove($hook, eventKey(true))) {
                throw new HttpError(404, t('Not found.'));
            }
            http_response_code(204);
            exit;
        }
        $event = $store->record($hook, eventKey(false), eventState());
        if ($event['deleted']) {
            throw new HttpError(410, t('The event has been deleted.'));
        }
        unset($event['deleted']);
        jsonResponse(['ok' => true] + $event);
    }
    allow($page === 'undo' ? 'POST' : 'GET');
    $store = new Store();
    $path = "/app/$hook";
    // A tag link names its tag, so that the receipt can link back to it.
    $tag = $_GET['tag'] ?? null;
    $tag = validUuid($tag) ? strtolower($tag) : null;
    $receipt = fn(string $key) => "Location: $path/done?key=$key" . ($tag === null ? '' : "&tag=$tag");
    if ($page === null) {
        header($receipt($store->record($hook, null, eventState())['key']), true, 303);
        exit;
    }
    if ($page === 'icon.png') {
        $icon = $store->icon($hook);
        header('Content-Type: image/png');
        echo $icon;
        exit;
    }
    $appearance = $store->appearance($hook);
    if ($page === 'info') {
        jsonResponse(['name' => $appearance['name'], 'emoji' => $appearance['emoji']]);
    }
    if ($page === 'manifest.webmanifest') {
        jsonResponse([
            'name' => $appearance['name'],
            'short_name' => $appearance['name'],
            // The setup page asks for a start address that records a given state.
            'start_url' => $path . ($appearance['toggle'] === null ? '' : stateQuery(eventState())),
            'scope' => $path,
            'display' => 'browser',
            'background_color' => $appearance['background_color'],
            'theme_color' => $appearance['background_color'],
            'icons' => [['src' => "$path/icon.png", 'sizes' => '180x180', 'type' => 'image/png']],
        ], 200, 'application/manifest+json');
    }
    if ($page === 'add') {
        showPage($path, $appearance);
    }
    $key = eventKey(true);
    $missing = new HttpError(404, t('Receipt not found. The event may have expired.'));
    if ($page === 'undo') {
        // Answer with a redirect, so that reloading the receipt sends nothing twice.
        $store->remove($hook, $key) || throw $missing;
        header($receipt($key), true, 303);
        exit;
    }
    showPage($path, $appearance, $store->event($hook, $key) ?? throw $missing, $tag);
}

$path = explode('?', $_SERVER['REQUEST_URI'], 2)[0];
try {
    if ($path === '/') {
        allow('GET', 'HEAD');
        showHome();
    }
    if (preg_match('~^/tag(?:/([^/]+)(?:/(edit|qr))?)?/?$~D', $path, $match)) {
        allow('GET', 'HEAD');
        $tag = rawurldecode($match[1] ?? '');
        if (!validUuid($tag)) {
            http_response_code(400);
            showPageError(t('Invalid'));
        }
        showHome(strtolower($tag), $match[2] ?? null);
    }
    if (preg_match('~^/api/([^/]+)/(endpoints|events)(?:/([^/]+))?$~D', $path, $match)) {
        api($match[1], $match[2], $match[3] ?? null);
    }
    if (preg_match('~^/hook/([^/]+)$~D', $path, $match)) {
        webhook($match[1], false, null);
    }
    if (preg_match('~^/app/([^/]+)(?:/(add|done|undo|info|manifest\.webmanifest|icon\.png))?$~D', $path, $match)) {
        webhook($match[1], true, $match[2] ?? null);
    }
    throw new HttpError(404, t('Not found.'));
} catch (Throwable $error) {
    if ($error instanceof HttpError) {
        $status = $error->getCode();
        $message = $error->getMessage();
    } else {
        error_log(sprintf('Event Hub: %s (%s) at %s:%d', $error::class, $error->getCode(), basename($error->getFile()), $error->getLine()));
        $status = 500;
        $message = t('An internal error occurred.');
    }
    if (str_starts_with($path, '/app/')) {
        http_response_code($status);
        // A plain “not found” on these pages means that the button is gone.
        $missing = $message === t('Not found.');
        showPageError(t('Something went wrong'), $missing ? t('Button not found. It may have been deleted.') : $message);
    }
    jsonResponse(['error' => $message], $status);
}
