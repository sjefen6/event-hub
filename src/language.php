<?php
declare(strict_types=1);

// English is the default. Norwegian wins when the client ranks it above English.
function language(): string
{
    static $language;
    if (isset($language)) {
        return $language;
    }
    $language = 'en';
    $best = 0.0;
    foreach (explode(',', $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '') as $range) {
        if (!preg_match('/\A\s*(en|nb|nn|no)(?:-[a-z0-9-]+)?\s*(?:;\s*q=([01](?:\.\d{0,3})?)\s*)?\z/i', $range, $match)) {
            continue;
        }
        $quality = (float) ($match[2] ?? 1);
        if ($quality > $best) {
            $best = $quality;
            $language = strtolower($match[1]) === 'en' ? 'en' : 'nb';
        }
    }
    return $language;
}

// The English text is the key. Texts are trusted HTML, so escape the values.
function t(string $text, array $values = []): string
{
    static $norwegian;
    if (language() === 'nb') {
        $norwegian ??= require __DIR__ . '/nb.php';
        $text = $norwegian[$text] ?? $text;
    }
    $replace = [];
    foreach ($values as $key => $value) {
        $replace['{' . $key . '}'] = $value;
    }
    return strtr($text, $replace);
}
