<?php

namespace App\Services\Admin;

use App\Models\Category;
use App\Services\FileUploadService;

class CategoryService
{

    public function __construct(private FileUploadService $fileUploadService)
    {
        
    }
    
   public function getAllCategoriesPaginated($parent_id = null, $search = null)
   {
       return Category::query()
           ->parent($parent_id)
           ->search($search)
           ->paginate(10);
   }

   public function getCategoriesForSelect($parent_id = null)
   {
        return Category::query()
            ->parent($parent_id)
            ->get();
   }

   public function getParentCategoriesForSelect()
   {
        return Category::query()
            ->where('parent_id', null)
            ->get();
   }

   public function makeCategory($data)
   {
        $data = sanitize_plain_fields($data, ['description_ar', 'description_en']);
        if (empty($data['slug']) && !empty($data['name_en'])) {
            $data['slug'] = unique_slug('categories', $data['name_en']);
        }
        if(isset($data['image'])){
             $data['image'] = $this->fileUploadService->upload($data['image'], 'categories' , $data['name_en']);
        }
        return Category::create($data);
   }

   public function updateCategory($id, $data)
   {
        $category = Category::findOrFail($id);
        $data = sanitize_plain_fields($data, ['description_ar', 'description_en']);
        if (array_key_exists('slug', $data) && empty($data['slug'])) {
            $data['slug'] = unique_slug('categories', $data['name_en'] ?? $category->name_en, $category->id);
        } elseif (!array_key_exists('slug', $data) && empty($category->slug)) {
            $data['slug'] = unique_slug('categories', $data['name_en'] ?? $category->name_en, $category->id);
        }
        if(isset($data['image'])){
            $data['image'] = $this->fileUploadService->updateImage($category->image, $data['image'], 'categories' , $data['name_en']);
        }
        $category->update($data);
        return $category;
   }

   public function deleteCategory($id)
   {
        $category = Category::findOrFail($id);
        if($category->image){
             \Illuminate\Support\Facades\Storage::disk('public')->delete($category->image);
        }
        return $category->delete();
   }

    public function getCategoryById($id)
    {
        return Category::findOrFail($id);
    }
}
