<?php

namespace App\Http\Requests\Payments;

use App\Http\Requests\BaseFormRequest;
use Illuminate\Validation\Rule;

class MidtransWebhookRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'order_id' => ['required', 'string', 'max:50'],
            'status_code' => ['required', 'string', 'max:10'],
            'gross_amount' => ['required', 'decimal:0,2', 'min:0.01'],
            'transaction_status' => [
                'required',
                Rule::in([
                    'capture',
                    'settlement',
                    'deny',
                    'expire',
                    'cancel',
                    'pending',
                    'failure',
                    'refund',
                    'chargeback',
                    'partial_refund',
                    'partial_chargeback',
                ]),
            ],
            'fraud_status' => ['nullable', Rule::in(['accept', 'challenge', 'deny'])],
            'transaction_id' => ['nullable', 'string', 'max:100'],
            'signature_key' => ['required', 'string', 'max:128'],
        ];
    }
}
