<?php

namespace App\Support;

class MessageRenderer
{
    /**
     * Ganti placeholder {{key}} atau {{ key }} dengan nilai variabel.
     */
    public static function render(string $body, array $variables = []): string
    {
        foreach ($variables as $key => $value) {
            $body = str_replace(
                ['{{'.$key.'}}', '{{ '.$key.' }}'],
                (string) $value,
                $body
            );
        }

        return $body;
    }
}
