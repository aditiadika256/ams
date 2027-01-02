<?php

namespace App\Domain\Sales\Payments;

use App\Exceptions\PaymentGatewayException;
use App\Models\PaymentAttempt;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;

class DuitkuGateway implements PaymentGateway
{
    public function createPayment(PaymentAttempt $attempt, array $customer): PaymentGatewayResult
    {
        if (! config('services.duitku.enabled')) {
            throw new PaymentGatewayException('Duitku payments are disabled.');
        }

        $merchantCode = $this->requiredConfig('services.duitku.merchant_code');
        $apiKey = $this->requiredConfig('services.duitku.api_key');
        $paymentMethod = $attempt->channel;
        if (! is_string($paymentMethod) || $paymentMethod === '') {
            throw new InvalidArgumentException('A Duitku payment method is required.');
        }

        $email = $this->customerValue($customer, 'email');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('A valid customer email is required for Duitku.');
        }

        $name = mb_substr(trim($this->customerValue($customer, 'name')), 0, 20);
        $productDetails = mb_substr(
            trim((string) ($customer['product_details'] ?? "Order {$attempt->local_reference}")),
            0,
            255,
        );
        $amount = $this->integerAmount((string) $attempt->amount);
        $signature = hash_hmac(
            'sha256',
            $merchantCode.$attempt->local_reference.$amount.$email.$paymentMethod,
            $apiKey,
        );
        $payload = [
            'merchantCode' => $merchantCode,
            'paymentAmount' => $amount,
            'paymentMethod' => $paymentMethod,
            'merchantOrderId' => $attempt->local_reference,
            'productDetails' => $productDetails,
            'email' => $email,
            'customerVaName' => $name,
            'callbackUrl' => $this->requiredConfig('services.duitku.callback_url'),
            'returnUrl' => $this->requiredConfig('services.duitku.return_url'),
            'signature' => $signature,
            'signatureVersion' => 2,
        ];

        if (isset($customer['phone']) && $customer['phone'] !== '') {
            $payload['phoneNumber'] = (string) $customer['phone'];
        }

        if ($attempt->expires_at) {
            if ($attempt->expires_at->isPast()) {
                throw new InvalidArgumentException('The payment attempt has expired.');
            }
            $payload['expiryPeriod'] = max(1, now()->diffInMinutes($attempt->expires_at));
        }

        $url = match (config('services.duitku.environment')) {
            'sandbox' => 'https://sandbox.duitku.com/webapi/api/merchant/v2/inquiry',
            'production' => 'https://passport.duitku.com/webapi/api/merchant/v2/inquiry',
            default => throw new InvalidArgumentException('Invalid Duitku environment.'),
        };

        try {
            $response = Http::connectTimeout(5)
                ->timeout(20)
                ->acceptJson()
                ->asJson()
                ->post($url, $payload);
        } catch (ConnectionException) {
            throw new PaymentGatewayException('Duitku gateway is unavailable.');
        }

        if (! $response->successful()) {
            throw new PaymentGatewayException('Duitku payment creation failed (HTTP '.$response->status().').');
        }

        $body = $response->json();
        if (! is_array($body) || ($body['statusCode'] ?? null) !== '00') {
            $code = is_array($body) ? (string) ($body['statusCode'] ?? 'unknown') : 'invalid_response';
            throw new PaymentGatewayException("Duitku rejected payment creation ({$code}).");
        }

        $providerReference = $body['reference'] ?? null;
        $paymentUrl = $body['paymentUrl'] ?? null;
        if (! is_string($providerReference) || $providerReference === '' || ! $this->isProviderUrl($paymentUrl)) {
            throw new PaymentGatewayException('Duitku returned an invalid payment response.');
        }

        return new PaymentGatewayResult($providerReference, $paymentUrl);
    }

    public function verifyNotification(array $payload): bool
    {
        $merchantCode = config('services.duitku.merchant_code');
        $apiKey = config('services.duitku.api_key');
        if (! is_string($merchantCode) || $merchantCode === '' || ! is_string($apiKey) || $apiKey === '') {
            return false;
        }

        $callbackMerchantCode = (string) ($payload['merchantCode'] ?? '');
        $signature = (string) ($payload['signature'] ?? '');
        if (! hash_equals($merchantCode, $callbackMerchantCode) || $signature === '') {
            return false;
        }

        $stringToSign = (string) ($payload['merchantCode'] ?? '')
            .(string) ($payload['amount'] ?? '')
            .(string) ($payload['merchantOrderId'] ?? '')
            .(string) ($payload['reference'] ?? '')
            .(string) ($payload['paymentCode'] ?? '')
            .(string) ($payload['resultCode'] ?? '')
            .(string) ($payload['publisherOrderId'] ?? '');

        return hash_equals(hash_hmac('sha256', $stringToSign, $apiKey), $signature);
    }

    public function parseNotification(array $payload): PaymentNotification
    {
        $resultCode = (string) $payload['resultCode'];

        return new PaymentNotification(
            localReference: (string) $payload['merchantOrderId'],
            providerReference: (string) $payload['reference'],
            amount: (string) $payload['amount'],
            status: $resultCode === '00' ? 'paid' : 'failed',
        );
    }

    private function requiredConfig(string $key): string
    {
        $value = config($key);
        if (! is_string($value) || trim($value) === '') {
            throw new PaymentGatewayException('Duitku payment configuration is incomplete.');
        }

        return $value;
    }

    private function customerValue(array $customer, string $key): string
    {
        $value = $customer[$key] ?? null;
        if (! is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException("Customer {$key} is required for Duitku.");
        }

        return $value;
    }

    private function integerAmount(string $amount): int
    {
        if (! preg_match('/^\d+(?:\.00)?$/', $amount) || (int) $amount < 1) {
            throw new InvalidArgumentException('Duitku requires a positive whole-number amount.');
        }

        return (int) $amount;
    }

    private function isProviderUrl(mixed $url): bool
    {
        if (! is_string($url) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && ($host === 'duitku.com' || Str::endsWith($host, '.duitku.com'));
    }
}
