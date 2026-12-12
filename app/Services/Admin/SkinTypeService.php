<?php

namespace App\Services\Admin;

use App\Models\SkinType;

class SkinTypeService
{
    public function getAllSkinTypesPagenated($search = null, ?string $target = null)
    {
        return SkinType::query()
            ->search($search)
            ->forTarget($target)
            ->paginate(10);
    }

    public function getAllSkinTypesForSelect(?string $target = null)
    {
       return SkinType::query()->forTarget($target)->get();
    }

    public function createSkinType($data)
    {
        return SkinType::create($data);
    }

    public function getSkinTypeById($id)
    {
        return SkinType::findOrFail($id);
    }

    public function updateSkinType($id, $data)
    {
        $skinType = SkinType::findOrFail($id);
        $skinType->update($data);
        return $skinType;
    }

    public function deleteSkinType($id)
    {
        $skinType = SkinType::findOrFail($id);
        return $skinType->delete();
    }
}
