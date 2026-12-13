<?php
declare(strict_types=1);

final class HttpError extends RuntimeException
{
    public function __construct(int $status, string $message)
    {
        parent::__construct($message, $status);
    }
}

// The kinds of toggle and their two states. A toggle starts with the first state.
const TOGGLES = ['on-off' => ['on', 'off'], 'start-stop' => ['start', 'stop']];

// The state if this kind of toggle has it, otherwise null.
function toggleState(?string $toggle, ?string $state): ?string
{
    return in_array($state, TOGGLES[$toggle] ?? [], true) ? $state : null;
}

function uuid(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

function validUuid(mixed $value): bool
{
    return is_string($value) &&
        preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/i', $value) === 1;
}

// The client's own ID for an event, from the address.
function eventKey(bool $required): ?string
{
    $key = $_GET['key'] ?? null;
    if ($key === null && !$required) {
        return null;
    }
    if (!validUuid($key)) {
        throw new HttpError(400, t('Invalid {key}.', ['key' => 'key']));
    }
    return strtolower($key);
}

// The state a client asks for on a toggle, or null to take the opposite of the current one.
function eventState(): ?string
{
    $state = $_GET['state'] ?? null;
    if ($state !== null && !is_string($state)) {
        throw new HttpError(400, t('Invalid {key}.', ['key' => 'state']));
    }
    return $state;
}

function userHash(string $guid): string
{
    if (!validUuid($guid)) {
        throw new HttpError(400, t('Use a random UUID v4 as the user key.'));
    }

    $hex = str_replace('-', '', strtolower($guid));
    // Ignore version and variant before rejecting simple repeated patterns.
    $digits = substr($hex, 0, 12) . substr($hex, 13, 3) . substr($hex, 17);
    if (strlen(count_chars($digits, 3)) < 5 || preg_match('/\A(.{1,6})\1+\z/', $digits)) {
        throw new HttpError(400, t('The user key is too simple.'));
    }
    return hash('sha256', strtolower($guid), true);
}

function endpointInput(bool $partial): array
{
    $contentType = explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0];
    if (strtolower(trim($contentType)) !== 'application/json') {
        throw new HttpError(415, t('Use application/json.'));
    }
    $body = file_get_contents('php://input', false, null, 0, 4097);
    if (strlen($body) > 4096) {
        throw new HttpError(413, t('The request is too large.'));
    }
    $data = json_decode($body, true, 8);
    $required = ['name', 'emoji', 'background_color'];
    if (!is_array($data) || !$data || array_diff(array_keys($data), [...$required, 'toggle'])
        || (!$partial && array_diff($required, array_keys($data)))) {
        throw new HttpError(422, t('Valid fields are name, emoji, background_color and toggle.'));
    }
    if (isset($data['toggle']) && !(is_string($data['toggle']) && isset(TOGGLES[$data['toggle']]))) {
        throw new HttpError(422, t('toggle must be on-off, start-stop or null.'));
    }
    foreach (array_diff_key($data, ['toggle' => null]) as $value) {
        if (!is_string($value)) {
            throw new HttpError(422, t('name, emoji and background_color must be strings.'));
        }
    }
    if (!$partial) {
        $data += ['toggle' => null];
    }
    if (isset($data['name'])) {
        $data['name'] = preg_replace('/\A\s+|\s+\z/u', '', $data['name']);
        if (!preg_match('/\A[^\p{Cc}]{1,80}\z/u', $data['name'])) {
            throw new HttpError(422, t('The name must have 1 to 80 characters.'));
        }
    }
    if (isset($data['background_color'])) {
        if (!preg_match('/\A#[a-f0-9]{6}\z/i', $data['background_color'])) {
            throw new HttpError(422, t('Use a color in the form #RRGGBB.'));
        }
        $data['background_color'] = strtoupper($data['background_color']);
    }
    if (isset($data['emoji'])) {
        $symbol = '\p{Extended_Pictographic}\x{FE0F}?\p{Emoji_Modifier}?';
        $flag = '\p{Regional_Indicator}{2}|\x{1F3F4}[\x{E0061}-\x{E007A}]+\x{E007F}';
        $keycap = '[0-9#*]\x{FE0F}?\x{20E3}';
        if (!preg_match('/\A.{1,64}\z/u', $data['emoji'])
            || !preg_match("/\A(?:$flag|$keycap|$symbol(?:\x{200D}$symbol)*)\z/u", $data['emoji'])) {
            throw new HttpError(422, t('Choose a single emoji.'));
        }
    }
    return $data;
}

function iconPng(string $emoji, string $color): string
{
    $archive = new ZipArchive();
    if ($archive->open(dirname(__DIR__) . '/assets/twemoji.zip', ZipArchive::RDONLY) !== true) {
        throw new RuntimeException('Could not open assets/twemoji.zip.');
    }
    // Some keyboards include an optional emoji presentation selector.
    $entry = str_replace("\u{FE0F}", '', $emoji) . '.png';
    $png = $archive->getFromName($entry);
    $archive->close();
    if ($png === false) {
        throw new HttpError(422, t('The emoji is not in the icon set.'));
    }

    $glyph = imagecreatefromstring($png);
    $icon = imagecreatetruecolor(180, 180);
    imagefill($icon, 0, 0, hexdec(substr($color, 1)));
    imagecopyresampled($icon, $glyph, 30, 30, 0, 0, 120, 120, imagesx($glyph), imagesy($glyph));
    ob_start();
    try {
        if (!imagepng($icon)) {
            throw new RuntimeException('Could not create the PNG icon.');
        }
        return ob_get_contents();
    } finally {
        ob_end_clean();
    }
}

function timestampFilter(mixed $value): string
{
    if (is_string($value) && preg_match(
        '/\A[1-9]\d{3}-\d{2}-\d{2}T[0-2]\d:[0-5]\d:[0-5]\d(?:\.\d{1,6})?(?:Z|[+-](?:0\d|1[0-3]):[0-5]\d|[+-]14:00)\z/',
        $value
    )) {
        try {
            $date = new DateTimeImmutable($value);
            if (!DateTimeImmutable::getLastErrors()) {
                return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
            }
        } catch (Exception) {
            // Return the same validation error as for an invalid date format.
        }
    }
    throw new HttpError(400, t('Timestamps must be ISO 8601 with a time zone.'));
}

function eventFilters(array $query): array
{
    if (array_diff(array_keys($query), ['endpoint_id', 'from', 'to', 'after_id', 'limit'])) {
        throw new HttpError(400, t('Unknown filter.'));
    }
    $filters = ['after_id' => 0, 'limit' => 100];
    foreach ($query as $key => $value) {
        $filters[$key] = match ($key) {
            'from', 'to' => timestampFilter($value),
            'endpoint_id' => validUuid($value) ? strtolower($value) : false,
            'limit' => filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]),
            'after_id' => filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]),
        };
        if ($filters[$key] === false) {
            throw new HttpError(400, t('Invalid {key}.', ['key' => $key]));
        }
    }
    if (isset($filters['from'], $filters['to']) && $filters['from'] >= $filters['to']) {
        throw new HttpError(400, t('from must be before to.'));
    }
    return $filters;
}
