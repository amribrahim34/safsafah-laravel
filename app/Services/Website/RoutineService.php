<?php

namespace App\Services\Website;

use App\Models\Routine;
use App\Services\Slug\SlugRedirectService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;

/** Public reads of routines, shared by the website and the mobile app. */
class RoutineService
{
    private const DEFAULT_LIMIT = 24;

    /**
     * Active routines, best match first.
     *
     * Concerns are strict: with concern ids, a routine must treat at least one of them.
     * Types are lenient: a routine linked to no type suits every type, otherwise it must list one.
     * Routines that match more of the given concerns come first, then the editor's sort order.
     *
     * @param  array{skinTypeIds?: array<int>, skinConcernIds?: array<int>, target?: ?string, search?: ?string, limit?: ?int}  $filters
     */
    public function list(array $filters = []): Collection
    {
        $typeIds = array_values(array_filter(array_map('intval', $filters['skinTypeIds'] ?? [])));
        $concernIds = array_values(array_filter(array_map('intval', $filters['skinConcernIds'] ?? [])));
        $limit = min(max((int) ($filters['limit'] ?? self::DEFAULT_LIMIT), 1), 50);

        $query = Routine::query()
            ->active()
            ->forTarget($filters['target'] ?? null)
            ->search($filters['search'] ?? null)
            ->withCount('steps')
            // Only prices are needed to total a card, so the products are loaded plain.
            ->with(['steps.product', 'skinTypes:id,name_ar,name_en,target', 'skinConcerns:id,name_ar,name_en,target']);

        if ($typeIds !== []) {
            $query->where(function ($q) use ($typeIds): void {
                $q->whereDoesntHave('skinTypes')
                    ->orWhereHas('skinTypes', fn ($t) => $t->whereIn('skin_types.id', $typeIds));
            });
        }

        if ($concernIds !== []) {
            $query->whereHas('skinConcerns', fn ($c) => $c->whereIn('skin_concerns.id', $concernIds))
                ->withCount(['skinConcerns as matching_concerns_count' => fn ($c) => $c->whereIn('skin_concerns.id', $concernIds)])
                ->orderByDesc('matching_concerns_count');
        }

        return $query->orderBy('sort_order')->orderBy('id')->limit($limit)->get();
    }

    /**
     * One active routine by its English or Arabic slug, or by a slug it used to have.
     *
     * @throws ModelNotFoundException
     */
    public function findBySlug(string $slug): Routine
    {
        $relations = [
            'steps.product' => fn ($q) => $q->with(ProductService::catalogRelations()),
            'skinTypes:id,name_ar,name_en,target',
            'skinConcerns:id,name_ar,name_en,target',
        ];

        $routine = Routine::query()->active()->bySlug($slug)->withCount('steps')->with($relations)->first();

        if (! $routine && ($id = app(SlugRedirectService::class)->resolveId('routines', $slug))) {
            $routine = Routine::query()->active()->withCount('steps')->with($relations)->find($id);
        }

        if (! $routine) {
            throw (new ModelNotFoundException())->setModel(Routine::class, [$slug]);
        }

        return $routine;
    }
}
