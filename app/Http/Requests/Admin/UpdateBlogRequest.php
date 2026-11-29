<?php

namespace App\Http\Requests\Admin;

use App\Models\Blog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBlogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('slug') && is_string($this->input('slug'))) {
            $trimmed = trim($this->input('slug'));
            $this->merge([
                'slug' => $trimmed === '' ? null : mb_strtolower($trimmed, 'UTF-8'),
            ]);
        }
    }

    public function rules(): array
    {
        $routeBlog = $this->route('blog');
        $blogId = $routeBlog instanceof Blog
            ? $routeBlog->id
            : (is_numeric($routeBlog) ? (int) $routeBlog : null);
        $blog = $blogId ? Blog::find($blogId) : null;

        $effectiveStatus = $this->input('status') ?? $blog?->status ?? Blog::STATUS_DRAFT;
        $requiresPublishedAt = $effectiveStatus === Blog::STATUS_PUBLISHED
            && ($this->exists('published_at') || $blog?->published_at === null);

        return [
            'title_ar'            => 'sometimes|string|max:255',
            'title_en'            => 'sometimes|nullable|string|max:255',
            'content_ar'          => 'sometimes|string',
            'content_en'          => 'sometimes|nullable|string',
            'slug'                => [
                'sometimes',
                'nullable',
                'string',
                'max:191',
                'regex:/^[\p{L}\p{N}]+(?:[-_][\p{L}\p{N}]+)*$/u',
                Rule::unique('blogs', 'slug')->ignore($blogId),
            ],
            'seo_title'           => 'sometimes|nullable|string|max:255',
            'meta_description'    => 'sometimes|nullable|string|max:160',
            'author_name'         => 'sometimes|nullable|string|max:255',
            'status'              => ['sometimes', 'required', 'string', Rule::in([Blog::STATUS_DRAFT, Blog::STATUS_PUBLISHED])],
            'featured_image'      => 'sometimes|nullable|image|max:2048',
            'og_image'            => $this->hasFile('og_image') ? 'sometimes|nullable|image|max:2048' : 'sometimes|nullable|string|max:500',
            'blog_category_ids'   => 'sometimes|nullable|array',
            'blog_category_ids.*' => 'exists:blog_categories,id',
            'published_at'        => $requiresPublishedAt
                ? ['required', 'date']
                : ['sometimes', 'nullable', 'date'],
        ];
    }
}
