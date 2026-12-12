<?php

namespace App\Services\Admin;

use App\Models\SkinConcern;
use App\Services\Admin\Concerns\ManagesSeoLandingResource;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class SkinConcernService
{
    use ManagesSeoLandingResource;

    public function getAllSkinConcernsPagenated(
        ?string $search = null,
        ?bool $isActive = null,
        int $perPage = 10,
        ?string $target = null
    ): LengthAwarePaginator {
        return SkinConcern::query()
            ->withCount('products')
            ->search($search)
            ->forTarget($target)
            ->when($isActive !== null, fn ($q) => $q->where('is_active', $isActive))
            ->paginate($perPage);
    }

    public function getAllSkinConcernsForSelect(?string $target = null): Collection
    {
        return SkinConcern::query()
            ->withCount('products')
            ->forTarget($target)
            ->get();
    }

    public function createSkinConcern(array $data): SkinConcern
    {
        /** @var SkinConcern */
        return $this->createLandingResource(SkinConcern::class, $data);
    }

    public function getSkinConcernById(int|string $id): SkinConcern
    {
        /** @var SkinConcern */
        return $this->findResourceById(SkinConcern::class, $id);
    }

    public function updateSkinConcern(int|string $id, array $data): SkinConcern
    {
        /** @var SkinConcern */
        return $this->updateLandingResource(SkinConcern::class, $id, $data);
    }

    public function deleteSkinConcern(int|string $id): ?bool
    {
        return $this->deleteLandingResource(SkinConcern::class, $id);
    }
}
