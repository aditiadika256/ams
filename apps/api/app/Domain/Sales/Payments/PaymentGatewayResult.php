<?php

namespace App\Domain\Sales\Payments;

final readonly class PaymentGatewayResult
{
    public function __construct(
        public ?string $providerReference,
        public string $paymentUrl,
    ) {}
}
