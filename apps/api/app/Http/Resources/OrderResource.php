<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

class OrderResource extends BaseResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'status' => $this->status,
            'total' => $this->total,
            'currency' => $this->currency,
            'payment_provider' => $this->payment_provider,
            'payment_reference' => $this->payment_reference,
            'payment_account_snapshot' => $this->payment_account_snapshot,
            'payment_received_by' => $this->payment_received_by,
            'payment_received_at' => $this->payment_received_at?->toIso8601String(),
            'snap_token' => $this->snap_token,
            'payment_url' => $this->whenLoaded(
                'paymentAttempts',
                fn () => $this->paymentAttempts->sortByDesc('id')->first()?->payment_url,
            ),
            'meta' => $this->meta,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'email' => $this->user->email,
            ]),
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
        ];
    }

    public function with(Request $request): array
    {
        return [];
    }
}
