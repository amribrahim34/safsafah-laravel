<?php

namespace App\Http\Requests\Website\Collaborator;

use Illuminate\Foundation\Http\FormRequest;

/** What a collaborator may change themselves. Status and rate are admin-only. */
class UpdateCollaboratorProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $social = ['nullable', 'url:http,https', 'max:500'];

        return [
            'instagram_url'  => $social,
            'tiktok_url'     => $social,
            'facebook_url'   => $social,
            'youtube_url'    => $social,
            'payout_method'  => 'nullable|string|max:50',
            'payout_details' => 'nullable|string|max:255',
        ];
    }
}
