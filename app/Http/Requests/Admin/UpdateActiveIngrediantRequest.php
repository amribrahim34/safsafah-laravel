<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ValidatesSeoLandingFields;
use Illuminate\Foundation\Http\FormRequest;

class UpdateActiveIngrediantRequest extends FormRequest
{
    use ValidatesSeoLandingFields;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $id = $this->route('active_ingredient');

        return $this->seoLandingRules('active_ingredients', is_numeric($id) ? (int) $id : null, true);
    }
}
