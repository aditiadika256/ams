<?php

namespace App\Domain\Sales;

use App\Http\Controllers\Controller;
use App\Models\PaymentAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PaymentAccountController extends Controller
{
    public function index(): JsonResponse
    {
        return $this->successResponse(
            PaymentAccount::query()->orderBy('sort_order')->orderBy('id')->get(),
            'Payment accounts retrieved successfully'
        );
    }

    public function store(Request $request): JsonResponse
    {
        $account = PaymentAccount::query()->create($request->validate([
            'bank_name' => ['required', 'string', 'max:100'],
            'account_holder' => ['required', 'string', 'max:150'],
            'account_number' => ['required', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ]));

        return $this->successResponse($account, 'Payment account created successfully', 201);
    }

    public function update(Request $request, PaymentAccount $paymentAccount): JsonResponse
    {
        $validated = $request->validate([
            'bank_name' => ['sometimes', 'required', 'string', 'max:100'],
            'account_holder' => ['sometimes', 'required', 'string', 'max:150'],
            'account_number' => ['sometimes', 'required', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:65535'],
        ]);

        if ($validated === []) {
            throw ValidationException::withMessages([
                'account' => 'At least one account field must be provided.',
            ]);
        }

        $paymentAccount->update($validated);

        return $this->successResponse($paymentAccount->refresh(), 'Payment account updated successfully');
    }
}
