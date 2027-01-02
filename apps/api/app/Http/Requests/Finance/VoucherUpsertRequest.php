<?php

namespace App\Http\Requests\Finance;

use App\Models\CheckoutVoucher;
use App\Models\Mentor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class VoucherUpsertRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge(['code' => strtoupper(trim((string) $this->input('code')))]);
        }
    }

    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && ($user->hasRole('superadmin') || $user->checkPermissionTo('finance-voucher.manage', 'web'));
    }

    public function rules(): array
    {
        $voucher = $this->route('voucher');

        return [
            'code' => [
                'required',
                'string',
                'max:100',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('checkout_vouchers', 'code')->ignore($voucher instanceof CheckoutVoucher ? $voucher->id : null),
            ],
            'scope' => ['required', Rule::in(['program', 'store', 'all'])],
            'discount_type' => ['required', Rule::in(['fixed', 'percent'])],
            'discount_value' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'minimum_subtotal' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'maximum_discount' => ['nullable', 'numeric', 'min:0.01', 'decimal:0,2'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
            'referral_mentor_id' => ['nullable', 'integer', 'exists:mentors,id'],
            'commission_rate' => ['nullable', 'numeric', 'min:0.01', 'max:100', 'decimal:0,2'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $discount = (float) $this->input('discount_value', 0);
                $scope = $this->input('scope');
                $mentorId = $this->input('referral_mentor_id');
                $rate = $this->input('commission_rate');

                if ($discount === 0.0 && ($mentorId === null || $scope !== 'program')) {
                    $validator->errors()->add('discount_value', 'Voucher harus memberi diskon atau referral Program.');
                }

                if ($this->input('discount_type') === 'percent' && $discount > 100) {
                    $validator->errors()->add('discount_value', 'Diskon persentase tidak boleh melebihi 100%.');
                }

                if ($mentorId !== null) {
                    if ($scope === 'store') {
                        $validator->errors()->add('referral_mentor_id', 'Referral Mentor hanya berlaku untuk Program.');
                    }
                    if ($rate === null || (float) $rate <= 0) {
                        $validator->errors()->add('commission_rate', 'Referral Mentor memerlukan komisi lebih dari 0%.');
                    }

                    $mentor = Mentor::query()->with('user')->find($mentorId);
                    if (! $mentor?->is_active || $mentor->user?->status !== 'active') {
                        $validator->errors()->add('referral_mentor_id', 'Penerima referral harus Mentor aktif.');
                    }
                } elseif ($rate !== null) {
                    $validator->errors()->add('commission_rate', 'Komisi hanya dapat diatur untuk voucher referral Mentor.');
                }
            },
        ];
    }
}
