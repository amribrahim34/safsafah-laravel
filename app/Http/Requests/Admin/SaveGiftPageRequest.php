<?php

namespace App\Http\Requests\Admin;

use App\Rules\GiftPicture;
use App\Support\GiftPages;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) and update (PUT) of a gift page. An update changes only the fields it sends. */
class SaveGiftPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->route('giftPage');
        $required = $id ? 'sometimes|required' : 'required';

        return [
            'slug' => [$id ? 'sometimes' : 'required', 'required', 'string', 'max:80', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('gift_pages', 'slug')->ignore($id)],
            'is_active' => 'sometimes|boolean',
            'buyer_gender' => "$required|in:male,female",
            'recipient' => [$id ? 'sometimes' : 'required', 'required', Rule::in(GiftPages::RECIPIENTS)],
            'nav_label' => "$required|string|max:40",
            'page_title' => "$required|string|max:70",
            'meta_description' => "$required|string|max:170",
            'headline' => "$required|string|max:60",
            'intro' => "$required|string|max:200",
            'background' => [$id ? 'sometimes' : 'required', 'required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'hero_images' => 'sometimes|nullable|array|max:5',
            'hero_images.*.image' => ['required', new GiftPicture],
            'hero_images.*.height' => 'required|integer|min:40|max:170',
            'featured_box_id' => 'sometimes|nullable|integer|exists:boxes,id',
            'featured_label' => 'sometimes|nullable|string|max:40',
            'group_order' => 'sometimes|nullable|array|max:'.count(GiftPages::GROUPS),
            'group_order.*' => ['distinct', Rule::in(GiftPages::GROUPS)],
            'card_heading' => "$required|string|max:60",
            'card_to' => "$required|string|max:40",
            'card_from' => "$required|string|max:40",
            'card_message' => "$required|string|max:150",
            'closing_heading' => "$required|string|max:70",
            'whatsapp_message' => "$required|string|max:300",
            // Every box of the page, in the order to show them.
            'boxes' => 'sometimes|array|max:60',
            'boxes.*.box_id' => 'required|integer|distinct|exists:boxes,id',
            'boxes.*.line' => 'required|string|max:70',
            'boxes.*.is_visible' => 'sometimes|boolean',
        ];
    }
}
