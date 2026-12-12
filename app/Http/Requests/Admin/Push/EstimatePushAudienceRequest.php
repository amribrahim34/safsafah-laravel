<?php

namespace App\Http\Requests\Admin\Push;

use Illuminate\Foundation\Http\FormRequest;

class EstimatePushAudienceRequest extends FormRequest
{
    use PushTargetRules;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return $this->targetRules();
    }
}
