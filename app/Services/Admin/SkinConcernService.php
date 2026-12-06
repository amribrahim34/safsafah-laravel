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
        int $perPage = 10
    ): LengthAwarePaginator {
        return $this->getPaginatedResources(SkinConcern::class, $search, $isActive, $perPage);
    }

    public function getAllSkinConcernsForSelect(): Collection
    {
        return $this->getResourcesForSelect(SkinConcern::class);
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
