<?php

namespace App\Services\WhatsApp;

final class SendResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly ?string $error = null,
        public readonly array $raw = [],
    ) {}

    public static function ok(array $raw = []): self
    {
        return new self(true, null, $raw);
    }

    public static function fail(string $error, array $raw = []): self
    {
        return new self(false, $error, $raw);
    }
}
