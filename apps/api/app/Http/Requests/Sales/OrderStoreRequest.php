<?php

namespace App\Http\Requests\Sales;

use App\Http\Requests\BaseFormRequest;
use Illuminate\Validation\Rule;

class OrderStoreRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'programs' => ['required', 'array', 'min:1'],
            'programs.*.id' => ['required', 'integer', 'distinct', 'exists:programs,id'],
            'programs.*.batch_id' => ['nullable', 'integer', 'exists:program_batches,id'],
            'programs.*.quantity' => ['sometimes', 'integer', 'min:1', 'max:1'],
            'programs.*.payment_mode' => ['sometimes', Rule::in(['full', 'installment'])],
            'programs.*.unit_price' => ['prohibited'],
            'programs.*.amount' => ['prohibited'],
            'payment_provider' => ['required', 'string', Rule::in($this->availableProviders())],
            'payment_channel' => [
                Rule::requiredIf($this->input('payment_provider') === 'duitku'),
                Rule::prohibitedIf($this->input('payment_provider') !== 'duitku'),
                'string',
                'max:50',
                Rule::in(config('services.duitku.payment_methods', [])),
            ],
            'payment_account_id' => [
                Rule::requiredIf($this->input('payment_provider') === 'manual_transfer'),
                Rule::prohibitedIf($this->input('payment_provider') !== 'manual_transfer'),
                Rule::exists('payment_accounts', 'id')->where('is_active', true),
            ],
            'payment_reference' => ['prohibited'],
            'payment_account_snapshot' => ['prohibited'],
            'snap_token' => ['prohibited'],
            'status' => ['prohibited'],
            'total' => ['prohibited'],
            'promo_code' => ['nullable', 'string', 'max:100'],
            'meta' => ['sometimes', 'array'],
            'notes' => ['sometimes', 'string', 'max:1000'],
        ];
    }

    private function availableProviders(): array
    {
        $providers = ['manual_transfer', 'cash_at_counter'];
        $duitkuMethods = config('services.duitku.payment_methods', []);

        if (
            config('services.duitku.enabled')
            && $duitkuMethods !== []
            && filled(config('services.duitku.merchant_code'))
            && filled(config('services.duitku.api_key'))
            && filled(config('services.duitku.callback_url'))
            && filled(config('services.duitku.return_url'))
        ) {
            $providers[] = 'duitku';
        }

        if (config('services.midtrans.enabled') && filled(config('services.midtrans.server_key'))) {
            $providers[] = 'midtrans';
        }

        return $providers;
    }
}
