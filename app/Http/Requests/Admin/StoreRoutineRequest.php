<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ValidatesRoutineFields;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StoreRoutineRequest extends FormRequest
{
    use ValidatesRoutineFields;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->routineRules();
    }

    public function withValidator(Validator $validator): void
    {
        $this->validateRoutineRelations($validator);
    }
}
