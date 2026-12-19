<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Admin\Concerns\ValidatesRoutineFields;
use App\Models\Routine;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRoutineRequest extends FormRequest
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
        $id = $this->route('routine');

        return $this->routineRules(is_numeric($id) ? (int) $id : null, true);
    }

    public function withValidator(Validator $validator): void
    {
        $id = $this->route('routine');
        $this->validateRoutineRelations($validator, is_numeric($id) ? Routine::find($id) : null);
    }
}
