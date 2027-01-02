<?php

namespace App\Http\Requests\Payments;

use App\Http\Requests\BaseFormRequest;

class DuitkuWebhookRequest extends BaseFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'merchantCode' => ['required', 'string', 'max:50'],
            'amount' => ['required', 'string', 'regex:/^\d+$/'],
            'merchantOrderId' => ['required', 'string', 'max:50'],
            'reference' => ['required', 'string', 'max:255'],
            'paymentCode' => ['required', 'string', 'max:100'],
            'resultCode' => ['required', 'string', 'in:00,01'],
            'publisherOrderId' => ['sometimes', 'nullable', 'string', 'max:100'],
            'signature' => ['required', 'string', 'max:128'],
        ];
    }
}
