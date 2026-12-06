<?php

namespace App\Services\Admin;

use App\Models\ActiveIngredient;
use App\Services\Admin\Concerns\ManagesSeoLandingResource;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class ActiveIngrediantService
{
    use ManagesSeoLandingResource;

    public function getAllActiveIngredientsPagenated(
        ?string $search = null,
        ?bool $isActive = null,
        int $perPage = 10
    ): LengthAwarePaginator {
        return $this->getPaginatedResources(ActiveIngredient::class, $search, $isActive, $perPage);
    }

    public function getAllActiveIngredientsForSelect(): Collection
    {
        return $this->getResourcesForSelect(ActiveIngredient::class);
    }

    public function createActiveIngredient(array $data): ActiveIngredient
    {
        /** @var ActiveIngredient */
        return $this->createLandingResource(ActiveIngredient::class, $data);
    }

    public function updateActiveIngredient(int|string $id, array $data): ActiveIngredient
    {
        /** @var ActiveIngredient */
        return $this->updateLandingResource(ActiveIngredient::class, $id, $data);
    }

    public function deleteActiveIngredient(int|string $id): ?bool
    {
        return $this->deleteLandingResource(ActiveIngredient::class, $id);
    }

    public function getActiveIngredientById(int|string $id): ActiveIngredient
    {
        /** @var ActiveIngredient */
        return $this->findResourceById(ActiveIngredient::class, $id);
    }
}
