<?php

namespace App\Domain\Sales\Payments;

use App\Exceptions\PaymentGatewayException;
use App\Models\PaymentAttempt;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;

class MidtransGateway implements PaymentGateway
{
    public function createPayment(PaymentAttempt $attempt, array $customer): PaymentGatewayResult
    {
        if (! config('services.midtrans.enabled')) {
            throw new PaymentGatewayException('Midtrans payments are disabled.');
        }

        $serverKey = $this->requiredConfig('services.midtrans.server_key');
        if (! preg_match('/^[A-Za-z0-9._~-]{1,50}$/', $attempt->local_reference)) {
            throw new InvalidArgumentException('The local reference is not valid for Midtrans.');
        }

        $email = $this->customerValue($customer, 'email');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('A valid customer email is required for Midtrans.');
        }

        $amount = $this->integerAmount((string) $attempt->amount);
        $name = trim($this->customerValue($customer, 'name'));
        $nameParts = preg_split('/\s+/', $name, 2) ?: [];
        $payload = [
            'transaction_details' => [
                'order_id' => $attempt->local_reference,
                'gross_amount' => $amount,
            ],
            'customer_details' => [
                'first_name' => $nameParts[0] ?? '',
                'last_name' => $nameParts[1] ?? '',
                'email' => $email,
            ],
        ];

        if (isset($customer['phone']) && $customer['phone'] !== '') {
            $payload['customer_details']['phone'] = (string) $customer['phone'];
        }

        if ($attempt->expires_at) {
            if ($attempt->expires_at->isPast()) {
                throw new InvalidArgumentException('The payment attempt has expired.');
            }
            $payload['expiry'] = [
                'start_time' => now()->format('Y-m-d H:i:s O'),
                'unit' => 'minutes',
                'duration' => max(1, now()->diffInMinutes($attempt->expires_at)),
            ];
        }

        $url = match (config('services.midtrans.environment')) {
            'sandbox' => 'https://app.sandbox.midtrans.com/snap/v1/transactions',
            'production' => 'https://app.midtrans.com/snap/v1/transactions',
            default => throw new InvalidArgumentException('Invalid Midtrans environment.'),
        };

        try {
            $response = Http::connectTimeout(5)
                ->timeout(20)
                ->acceptJson()
                ->asJson()
                ->withBasicAuth($serverKey, '')
                ->post($url, $payload);
        } catch (ConnectionException) {
            throw new PaymentGatewayException('Midtrans gateway is unavailable.');
        }

        if (! $response->successful()) {
            throw new PaymentGatewayException('Midtrans payment creation failed (HTTP '.$response->status().').');
        }

        $body = $response->json();
        $paymentUrl = is_array($body) ? ($body['redirect_url'] ?? null) : null;
        $token = is_array($body) ? ($body['token'] ?? null) : null;
        if (! is_string($token) || $token === '' || ! $this->isProviderUrl($paymentUrl)) {
            throw new PaymentGatewayException('Midtrans returned an invalid payment response.');
        }

        return new PaymentGatewayResult(null, $paymentUrl);
    }

    public function verifyNotification(array $payload): bool
    {
        $serverKey = config('services.midtrans.server_key');
        if (! is_string($serverKey) || $serverKey === '') {
            return false;
        }

        $signature = (string) ($payload['signature_key'] ?? '');
        if ($signature === '') {
            return false;
        }

        $expected = hash(
            'sha512',
            (string) ($payload['order_id'] ?? '')
                .(string) ($payload['status_code'] ?? '')
                .(string) ($payload['gross_amount'] ?? '')
                .$serverKey,
        );

        return hash_equals($expected, $signature);
    }

    public function parseNotification(array $payload): PaymentNotification
    {
        $status = (string) $payload['transaction_status'];
        $fraudStatus = (string) ($payload['fraud_status'] ?? '');
        $normalizedStatus = match (true) {
            in_array($status, ['capture', 'settlement'], true) && $fraudStatus === 'deny' => 'failed',
            $status === 'settlement' => 'paid',
            $status === 'capture' && $fraudStatus === 'accept' => 'paid',
            $status === 'pending', $status === 'capture' => 'pending',
            $status === 'expire' => 'expired',
            in_array($status, ['refund', 'chargeback', 'partial_refund', 'partial_chargeback'], true) => 'reversed',
            in_array($status, ['deny', 'cancel', 'failure'], true) => 'failed',
            default => throw new InvalidArgumentException('Unsupported Midtrans transaction status.'),
        };

        return new PaymentNotification(
            localReference: (string) $payload['order_id'],
            providerReference: isset($payload['transaction_id']) ? (string) $payload['transaction_id'] : null,
            amount: (string) $payload['gross_amount'],
            status: $normalizedStatus,
        );
    }

    private function requiredConfig(string $key): string
    {
        $value = config($key);
        if (! is_string($value) || trim($value) === '') {
            throw new PaymentGatewayException('Midtrans payment configuration is incomplete.');
        }

        return $value;
    }

    private function customerValue(array $customer, string $key): string
    {
        $value = $customer[$key] ?? null;
        if (! is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException("Customer {$key} is required for Midtrans.");
        }

        return $value;
    }

    private function integerAmount(string $amount): int
    {
        if (! preg_match('/^\d+(?:\.00)?$/', $amount) || (int) $amount < 1) {
            throw new InvalidArgumentException('Midtrans requires a positive whole-number amount.');
        }

        return (int) $amount;
    }

    private function isProviderUrl(mixed $url): bool
    {
        if (! is_string($url) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && ($host === 'midtrans.com' || Str::endsWith($host, '.midtrans.com'));
    }
}
