<?php

namespace App\Domain\Sales\Payments;

use App\Actions\Access\ConfirmPaidOrder;
use App\Domain\Sales\CheckoutVoucherService;
use App\Exceptions\DomainConflictException;
use App\Exceptions\PaymentGatewayException;
use App\Exceptions\PaymentSignatureException;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\StoreOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;

class PaymentAttemptService
{
    public function __construct(
        private readonly ConfirmPaidOrder $confirmPaidOrder,
        private readonly CheckoutVoucherService $vouchers,
        private readonly DuitkuGateway $duitkuGateway,
        private readonly MidtransGateway $midtransGateway,
    ) {}

    public function createProviderPayment(PaymentAttempt $attempt, array $customer): PaymentAttempt
    {
        $gateway = $this->gateway($attempt->provider);

        $attempt = DB::transaction(function () use ($attempt): PaymentAttempt {
            $attempt = PaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            if ($attempt->status !== 'pending' || $attempt->payment_url !== null) {
                throw new DomainConflictException(
                    'PAYMENT_ATTEMPT_NOT_CREATABLE',
                    'Payment attempt is not available for provider creation.',
                    ['payment_attempt_id' => $attempt->id],
                );
            }

            $attempt->update(['status' => 'creating']);

            return $attempt;
        });

        try {
            $result = $gateway->createPayment($attempt, $customer);
        } catch (PaymentGatewayException|InvalidArgumentException $exception) {
            PaymentAttempt::query()
                ->whereKey($attempt->id)
                ->where('status', 'creating')
                ->update(['status' => 'failed']);

            throw $exception;
        }

        return DB::transaction(function () use ($attempt, $result): PaymentAttempt {
            $attempt = PaymentAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            if ($attempt->status !== 'creating') {
                throw new DomainConflictException(
                    'PAYMENT_ATTEMPT_STATE_CHANGED',
                    'Payment attempt changed while the provider request was in progress.',
                    ['payment_attempt_id' => $attempt->id],
                );
            }

            $attempt->update([
                'provider_reference' => $result->providerReference,
                'payment_url' => $result->paymentUrl,
                'status' => 'pending',
            ]);

            return $attempt->refresh();
        });
    }

    public function handleNotification(string $provider, array $payload): void
    {
        $gateway = $this->gateway($provider);
        if (! $gateway->verifyNotification($payload)) {
            throw new PaymentSignatureException;
        }

        $notification = $gateway->parseNotification($payload);
        DB::transaction(function () use ($provider, $notification): void {
            $attempt = PaymentAttempt::query()
                ->where('provider', $provider)
                ->where('local_reference', $notification->localReference)
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->normalizeAmount((string) $attempt->amount) !== $this->normalizeAmount($notification->amount)) {
                throw new DomainConflictException(
                    'PAYMENT_AMOUNT_MISMATCH',
                    'Nominal callback tidak sama dengan nominal payment attempt.',
                    ['payment_attempt_id' => $attempt->id],
                );
            }

            $payable = $attempt->payable()->lockForUpdate()->firstOrFail();
            if (! $payable instanceof Order && ! $payable instanceof StoreOrder) {
                throw new RuntimeException('Payment attempt is linked to an unsupported order type.');
            }

            if ($attempt->status === 'cancelled' && $notification->status !== 'paid') {
                return;
            }

            if ($attempt->status === 'reversed') {
                return;
            }

            $providerReference = $attempt->provider_reference ?: $notification->providerReference;

            if ($notification->status === 'paid') {
                if ($this->isCancelled($payable)) {
                    throw new DomainConflictException(
                        'PAYMENT_FOR_CANCELLED_ORDER',
                        'Payment was received for a cancelled order and requires reconciliation.',
                        ['payment_attempt_id' => $attempt->id],
                    );
                }

                if ($payable instanceof Order && $payable->status !== 'paid') {
                    $this->confirmPaidOrder->handle($payable, $notification->amount);
                } elseif ($payable instanceof StoreOrder) {
                    $payable->update(['payment_status' => 'paid']);
                    $this->vouchers->consumeForOrder($payable);
                }

                $attempt->update([
                    'provider_reference' => $providerReference,
                    'status' => 'paid',
                    'paid_at' => $attempt->paid_at ?? now(),
                ]);

                return;
            }

            if ($attempt->status === 'paid' && in_array($notification->status, ['failed', 'expired', 'reversed'], true)) {
                $this->recordReversal($attempt, $payable, $providerReference);

                return;
            }

            if ($notification->status === 'reversed') {
                $this->recordReversal($attempt, $payable, $providerReference);

                return;
            }

            if (in_array($notification->status, ['failed', 'expired'], true)) {
                if ($payable instanceof Order) {
                    $this->confirmPaidOrder->mark($payable, $notification->status);
                } else {
                    $payable->update(['payment_status' => $notification->status]);
                    $this->vouchers->releaseForOrder($payable);
                }

                $attempt->update([
                    'provider_reference' => $providerReference,
                    'status' => $notification->status,
                ]);

                return;
            }

            if ($attempt->status === 'pending') {
                $attempt->update(['provider_reference' => $providerReference]);
            }
        });
    }

    private function recordReversal(PaymentAttempt $attempt, Order|StoreOrder $payable, ?string $providerReference): void
    {
        $attempt->update([
            'provider_reference' => $providerReference,
            'status' => 'reversed',
        ]);

        if ($payable instanceof Order && $payable->status === 'paid') {
            $payable->update(['status' => 'payment_reversed']);
        } elseif ($payable instanceof StoreOrder) {
            $payable->update(['payment_status' => 'reversed']);
        }

        Log::warning('Payment provider reported a reversal; finance reconciliation is required.', [
            'payment_attempt_id' => $attempt->id,
        ]);
    }

    private function gateway(string $provider): PaymentGateway
    {
        return match ($provider) {
            'duitku' => $this->duitkuGateway,
            'midtrans' => $this->midtransGateway,
            default => throw new InvalidArgumentException('Unsupported payment provider.'),
        };
    }

    private function isCancelled(Order|StoreOrder $payable): bool
    {
        return $payable->status === 'cancelled';
    }

    private function normalizeAmount(string $amount): string
    {
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $amount)) {
            throw new InvalidArgumentException('The payment amount is invalid.');
        }

        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');

        return ltrim($whole, '0').'.'.substr(str_pad($fraction, 2, '0'), 0, 2);
    }
}
