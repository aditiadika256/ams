<?php

namespace App\Http\Requests\Store;

use App\Http\Requests\BaseFormRequest;
use Illuminate\Validation\Rule;

class StoreOrderStoreRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $provider = $this->input('payment_provider');

        return [
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer', 'distinct', 'exists:store_products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10'],
            'payment_method' => ['required', Rule::in(['points', 'cash'])],
            'payment_provider' => [
                'nullable',
                'string',
                Rule::in($this->availableProviders()),
            ],
            'payment_channel' => [
                Rule::requiredIf($provider === 'duitku'),
                Rule::prohibitedIf($provider !== 'duitku'),
                'string',
                'max:50',
                Rule::in(config('services.duitku.payment_methods', [])),
            ],
            'payment_account_id' => [
                Rule::requiredIf($provider === 'manual_transfer'),
                Rule::prohibitedIf($provider !== 'manual_transfer'),
                Rule::exists('payment_accounts', 'id')->where('is_active', true),
            ],
            'shipping_method' => [
                'required',
                'string',
                Rule::in(array_keys(config('services.store.shipping_options', []))),
            ],
            'shipping_name' => ['required', 'string', 'max:150'],
            'shipping_phone' => ['required', 'string', 'max:30'],
            'shipping_address' => [
                Rule::requiredIf($this->input('shipping_method') !== 'pickup_branch'),
                'nullable',
                'string',
                'max:500',
            ],
            'shipping_city' => ['nullable', 'string', 'max:100'],
            'shipping_postal_code' => ['nullable', 'string', 'max:10'],
            'promo_code' => ['nullable', 'string', 'max:100'],
            'shipping_voucher_code' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function after(): array
    {
        return [
            function ($validator): void {
                if (
                    $this->input('payment_provider') === 'cash_at_counter'
                    && $this->input('shipping_method') !== 'pickup_branch'
                ) {
                    $validator->errors()->add(
                        'payment_provider',
                        'Pembayaran tunai di kantor hanya tersedia untuk pengambilan di cabang.',
                    );
                }

                if ($this->filled('promo_code') && $this->input('payment_method') === 'points') {
                    $validator->errors()->add(
                        'promo_code',
                        'Voucher produk hanya berlaku untuk pembayaran produk dengan uang.',
                    );
                }

                if ($this->filled('shipping_voucher_code') && $this->input('shipping_method') === 'pickup_branch') {
                    $validator->errors()->add(
                        'shipping_voucher_code',
                        'Voucher pengiriman tidak berlaku untuk pengambilan mandiri.',
                    );
                }
            },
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
