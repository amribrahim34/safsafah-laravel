<?php

namespace App\Http\Requests\Admin\Accounting;

use App\Enums\AccountTypeEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $accountId = $this->route('account')?->id;

        return [
            'code'      => ['required', 'string', 'max:20', Rule::unique('accounts', 'code')->ignore($accountId)],
            'name_en'   => 'required|string|max:255',
            'name_ar'   => 'required|string|max:255',
            'type'      => ['required', Rule::in(AccountTypeEnum::values())],
            'parent_id' => ['nullable', 'integer', 'exists:accounts,id', Rule::notIn(array_filter([$accountId]))],
            'is_cash'   => 'sometimes|boolean',
            'is_active' => 'sometimes|boolean',
        ];
    }
}
