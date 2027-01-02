<?php

namespace App\Domain\Sales\Payments;

use App\Models\PaymentAttempt;

interface PaymentGateway
{
    public function createPayment(PaymentAttempt $attempt, array $customer): PaymentGatewayResult;

    public function verifyNotification(array $payload): bool;

    public function parseNotification(array $payload): PaymentNotification;
}
