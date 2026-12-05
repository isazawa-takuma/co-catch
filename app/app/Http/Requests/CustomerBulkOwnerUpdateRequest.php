<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerBulkOwnerUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'customer_ids' => ['required', 'array', 'min:1'],
            'customer_ids.*' => ['integer', 'exists:opnavi_customers,id'],
            'owner_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'appointment')->where('is_active', true)],
            'redirect_to' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'customer_ids.required' => 'コール担当を一括設定する顧客を選択してください。',
            'customer_ids.min' => 'コール担当を一括設定する顧客を選択してください。',
            'owner_id.exists' => '有効なアポインターを選択してください。',
        ];
    }
}
