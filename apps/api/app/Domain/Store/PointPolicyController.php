<?php

namespace App\Domain\Store;

use App\Http\Controllers\Controller;
use App\Models\PointBurnPolicy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PointPolicyController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->policyData(PointBurnPolicy::global()),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'expiry_days' => ['required', 'integer', 'min:1', 'max:3650'],
        ]);

        $policy = PointBurnPolicy::global();
        $policy->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Kebijakan masa berlaku poin berhasil diperbarui.',
            'data' => $this->policyData($policy->refresh()),
        ]);
    }

    private function policyData(PointBurnPolicy $policy): array
    {
        return [
            'expiry_days' => $policy->expiry_days,
        ];
    }
}
