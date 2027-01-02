<?php

namespace App\Domain\Sales;

use App\Domain\Sales\Payments\PaymentAttemptService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\MidtransWebhookRequest;
use Illuminate\Http\JsonResponse;

class MidtransWebhookController extends Controller
{
    public function handle(MidtransWebhookRequest $request, PaymentAttemptService $payments): JsonResponse
    {
        $payments->handleNotification('midtrans', $request->validated());

        return $this->successResponse(null, 'Midtrans notification processed');
    }
}
