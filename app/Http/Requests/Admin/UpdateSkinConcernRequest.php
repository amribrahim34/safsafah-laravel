<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ValidatesSeoLandingFields;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSkinConcernRequest extends FormRequest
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
        $id = $this->route('skin_concern');

        return array_merge($this->seoLandingRules('skin_concerns', is_numeric($id) ? (int) $id : null, true), [
            'target' => 'sometimes|string|in:skin,hair',
        ]);
    }
}
