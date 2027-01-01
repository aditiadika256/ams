<?php

namespace App\Domain\Sales;

use App\Domain\Sales\Payments\PaymentAttemptService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\DuitkuWebhookRequest;
use Illuminate\Http\JsonResponse;

class DuitkuWebhookController extends Controller
{
    public function handle(DuitkuWebhookRequest $request, PaymentAttemptService $payments): JsonResponse
    {
        $payments->handleNotification('duitku', $request->validated());

        return $this->successResponse(null, 'Duitku notification processed');
    }
}
