<?php

namespace App\Domain\Sales\Payments;

final readonly class PaymentNotification
{
    public function __construct(
        public string $localReference,
        public ?string $providerReference,
        public string $amount,
        public string $status,
    ) {}
}
