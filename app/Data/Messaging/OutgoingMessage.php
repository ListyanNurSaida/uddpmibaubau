<?php

namespace App\Data\Messaging;

final readonly class OutgoingMessage
{
    /**
     * @param  string  $to  Nomor tujuan format internasional tanpa "+" (mis. 6281234567890).
     * @param  array<string, string>  $variables  Nilai placeholder (untuk template WhatsApp provider).
     */
    public function __construct(
        public string $channel,
        public string $to,
        public string $body,
        public ?string $providerTemplateName = null,
        public array $variables = [],
        public ?string $reference = null,
    ) {}
}
