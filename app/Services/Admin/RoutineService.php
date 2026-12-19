<?php

namespace App\Services\Admin;

use App\Models\Routine;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class RoutineService
{
    public function getAllRoutinesPaginated(
        ?string $search = null,
        ?bool $isActive = null,
        int $perPage = 10,
        ?string $target = null
    ): LengthAwarePaginator {
        return Routine::query()
            ->withCount('steps')
            ->search($search)
            ->forTarget($target)
            ->when($isActive !== null, fn ($q) => $q->where('is_active', $isActive))
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    public function getAllRoutinesForSelect(?string $target = null): Collection
    {
        return Routine::query()
            ->withCount('steps')
            ->forTarget($target)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function getRoutineById(int|string $id): Routine
    {
        return Routine::query()
            ->withCount('steps')
            ->with($this->detailRelations())
            ->findOrFail($id);
    }

    public function createRoutine(array $data): Routine
    {
        $steps = $data['steps'] ?? [];
        $typeIds = $data['skin_type_ids'] ?? [];
        $concernIds = $data['skin_concern_ids'] ?? [];
        unset($data['steps'], $data['skin_type_ids'], $data['skin_concern_ids']);

        $data['is_active'] = $data['is_active'] ?? true;
        $data['sort_order'] = $data['sort_order'] ?? 0;

        if (empty($data['slug_en'])) {
            $data['slug_en'] = unique_localized_slug('routines', $data['name_en'] ?? null, $data['name_ar'] ?? null, null, 'routine', 'slug_en');
        }
        if (empty($data['slug_ar'])) {
            $data['slug_ar'] = $this->arabicSlug($data['name_ar'] ?? null, $data['name_en'] ?? null);
        }

        $routine = DB::transaction(function () use ($data, $steps, $typeIds, $concernIds): Routine {
            $routine = Routine::create($data);
            $this->replaceSteps($routine, $steps);
            $routine->skinTypes()->sync($typeIds);
            $routine->skinConcerns()->sync($concernIds);

            return $routine;
        });

        return $this->getRoutineById($routine->id);
    }

    public function updateRoutine(int|string $id, array $data): Routine
    {
        $routine = Routine::findOrFail($id);

        $hasSteps = array_key_exists('steps', $data);
        $hasTypes = array_key_exists('skin_type_ids', $data);
        $hasConcerns = array_key_exists('skin_concern_ids', $data);
        $steps = $data['steps'] ?? [];
        $typeIds = $data['skin_type_ids'] ?? [];
        $concernIds = $data['skin_concern_ids'] ?? [];
        unset($data['steps'], $data['skin_type_ids'], $data['skin_concern_ids']);

        foreach (['is_active', 'sort_order'] as $key) {
            if (array_key_exists($key, $data) && $data[$key] === null) {
                unset($data[$key]);
            }
        }

        $nameEn = $data['name_en'] ?? $routine->name_en;
        $nameAr = $data['name_ar'] ?? $routine->name_ar;

        if ((array_key_exists('slug_en', $data) && empty($data['slug_en']))
            || (! array_key_exists('slug_en', $data) && empty($routine->slug_en))
        ) {
            $data['slug_en'] = unique_localized_slug('routines', $nameEn, $nameAr, (int) $routine->id, 'routine', 'slug_en');
        }
        if ((array_key_exists('slug_ar', $data) && empty($data['slug_ar']))
            || (! array_key_exists('slug_ar', $data) && empty($routine->slug_ar))
        ) {
            $data['slug_ar'] = $this->arabicSlug($nameAr, $nameEn, (int) $routine->id);
        }

        DB::transaction(function () use ($routine, $data, $hasSteps, $steps, $hasTypes, $typeIds, $hasConcerns, $concernIds): void {
            $routine->update($data);

            if ($hasSteps) {
                $this->replaceSteps($routine, $steps);
            }
            if ($hasTypes) {
                $routine->skinTypes()->sync($typeIds);
            }
            if ($hasConcerns) {
                $routine->skinConcerns()->sync($concernIds);
            }
        });

        return $this->getRoutineById($routine->id);
    }

    public function deleteRoutine(int|string $id): ?bool
    {
        return Routine::findOrFail($id)->delete();
    }

    /** The list order is the step order. */
    private function replaceSteps(Routine $routine, array $steps): void
    {
        $routine->steps()->delete();

        foreach (array_values($steps) as $index => $step) {
            $frequency = $step['frequency'] ?? 'daily';

            $routine->steps()->create([
                'product_id' => $step['product_id'],
                'position' => $index + 1,
                'step_label_en' => $step['step_label_en'] ?? null,
                'step_label_ar' => $step['step_label_ar'] ?? null,
                'period' => $step['period'] ?? 'both',
                'frequency' => $frequency,
                // Only "N times a week" carries a number.
                'times_per_week' => $frequency === 'times_per_week' ? ($step['times_per_week'] ?? null) : null,
                'amount_en' => $step['amount_en'] ?? null,
                'amount_ar' => $step['amount_ar'] ?? null,
                'instructions_en' => $step['instructions_en'] ?? null,
                'instructions_ar' => $step['instructions_ar'] ?? null,
                'wait_minutes' => $step['wait_minutes'] ?? null,
                'warning_en' => $step['warning_en'] ?? null,
                'warning_ar' => $step['warning_ar'] ?? null,
                'is_optional' => (bool) ($step['is_optional'] ?? false),
            ]);
        }
    }

    private function arabicSlug(?string $nameAr, ?string $nameEn, ?int $ignoreId = null): string
    {
        if ($nameAr !== null && trim($nameAr) !== '') {
            $slug = unique_arabic_slug('routines', $nameAr, $ignoreId, 'slug_ar');
            if ($slug !== null) {
                return $slug;
            }
        }

        return unique_localized_slug('routines', $nameEn, $nameAr, $ignoreId, 'routine', 'slug_ar');
    }

    /**
     * @return array<int|string, mixed>
     */
    private function detailRelations(): array
    {
        return [
            'steps.product' => fn ($q) => $q->with('brand:id,name_ar,name_en'),
            'skinTypes:id,name_ar,name_en,target',
            'skinConcerns:id,name_ar,name_en,target',
        ];
    }
}
