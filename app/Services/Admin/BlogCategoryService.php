<?php

namespace App\Services\Admin;

use App\Models\BlogCategory;

class BlogCategoryService
{
    public function getForSelect()
    {
        return BlogCategory::query()->latest()->get();
    }

    public function getAllPaginated($search = null)
    {
        return BlogCategory::query()
            ->search($search)
            ->latest()
            ->paginate(15);
    }

    public function getById($id)
    {
        return BlogCategory::findOrFail($id);
    }

    public function create($data)
    {
        $data['slug'] = unique_localized_slug(
            'blog_categories',
            $data['name_en'] ?? null,
            $data['name_ar'] ?? null,
            default: 'category'
        );

        return BlogCategory::create($data);
    }

    public function update($id, $data)
    {
        $category = BlogCategory::findOrFail($id);

        if (isset($data['name_ar']) || isset($data['name_en'])) {
            $data['slug'] = unique_localized_slug(
                'blog_categories',
                $data['name_en'] ?? $category->name_en,
                $data['name_ar'] ?? $category->name_ar,
                $category->id,
                default: 'category'
            );
        }

        $category->update($data);

        return $category;
    }

    public function delete($id)
    {
        $category = BlogCategory::findOrFail($id);

        return $category->delete();
    }
}
