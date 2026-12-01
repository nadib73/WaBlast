<?php

namespace App\Support;

class MessageRenderer
{
    /**
     * Ganti placeholder {{key}} atau {{ key }} (case-insensitive) dengan nilai variabel.
     *
     * @param  array<string, scalar|\Stringable|null>  $variables
     */
    public static function render(string $body, array $variables = []): string
    {
        if ($variables === []) {
            return $body;
        }

        $normalized = [];

        foreach ($variables as $key => $value) {
            $normalized[strtolower((string) $key)] = (string) $value;
        }

        return (string) preg_replace_callback(
            '/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/',
            static function (array $matches) use ($normalized): string {
                $lookup = strtolower($matches[1]);

                return $normalized[$lookup] ?? $matches[0];
            },
            $body,
        );
    }
}
