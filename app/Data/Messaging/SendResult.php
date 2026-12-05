<?php

namespace App\Data\Messaging;

final readonly class SendResult
{
    private function __construct(
        public bool $success,
        public ?string $providerMessageId,
        public ?string $error,
        public bool $retryable,
    ) {}

    public static function sent(string $providerMessageId): self
    {
        return new self(true, $providerMessageId, null, false);
    }

    public static function failed(string $error, bool $retryable): self
    {
        return new self(false, null, mb_substr($error, 0, 500), $retryable);
    }
}
