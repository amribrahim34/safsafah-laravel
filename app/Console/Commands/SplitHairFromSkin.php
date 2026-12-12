<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Product;
use App\Models\SkinConcern;
use App\Models\SkinType;
use App\Support\CareTarget;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One-off clean-up for the hair/skin split.
 *
 *   php artisan catalog:split-hair            # shows what would change, changes nothing
 *   php artisan catalog:split-hair --apply    # marks hair types/concerns and sets product types
 *   php artisan catalog:split-hair --apply --fix
 *       # also takes skin values off hair products and hair values off the others
 *
 * Take a database backup before --apply.
 */
class SplitHairFromSkin extends Command
{
    protected $signature = 'catalog:split-hair
        {--apply : Write the changes (without it nothing is saved)}
        {--fix : With --apply, also remove values of the wrong group from each product}';

    protected $description = 'Separate hair types/concerns from skin ones and set each product type from its categories';

    /** Words that mark a type or concern as about hair. */
    private const HAIR_EN = '/\b(hair|scalp|frizz|split ends?|detangl\w*|curly|blonde|color-treated)\b/i';
    private const HAIR_AR = ['شعر', 'فروة', 'تقصف', 'هيشان', 'تشابك'];

    /** Never hair, even though the words appear (hair removal is a body product). */
    private const NOT_HAIR_EN = '/\b(removal|lash\w*|brow\w*)\b/i';
    private const NOT_HAIR_AR = ['إزالة', 'ازالة', 'رموش', 'حواجب'];

    /** Root category words, checked against the root's English name and slug. */
    private const HAIR_ROOT = '/hair/i';
    private const BODY_ROOT = '/body|shav|groom|perfume|cologne|vitamin|supplement|deodor/i';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $fix = (bool) $this->option('fix');

        if ($fix && ! $apply) {
            $this->warn('--fix only works together with --apply. Showing a preview of both.');
        }

        $this->line($apply ? '<comment>APPLY mode: changes will be saved.</comment>' : '<info>Preview only. Nothing is saved. Add --apply to save.</info>');

        $hairTypeIds = $this->classify(SkinType::query()->orderBy('id')->get(), 'Types that become HAIR');
        $hairConcernIds = $this->classify(SkinConcern::query()->orderBy('id')->get(), 'Concerns that become HAIR');

        $productTypes = $this->productTypes();
        $counts = collect($productTypes)->countBy()->sortKeys();
        $this->newLine();
        $this->info('Product types from categories:');
        $this->table(['type', 'products'], $counts->map(fn ($n, $type) => [$type, $n])->values()->all());

        $fixes = $this->plannedFixes($productTypes, $hairTypeIds, $hairConcernIds);

        if (! $apply) {
            return self::SUCCESS;
        }

        DB::transaction(function () use ($hairTypeIds, $hairConcernIds, $productTypes, $fix, $fixes) {
            SkinType::query()->update(['target' => CareTarget::SKIN]);
            SkinType::query()->whereIn('id', $hairTypeIds)->update(['target' => CareTarget::HAIR]);
            SkinConcern::query()->update(['target' => CareTarget::SKIN]);
            SkinConcern::query()->whereIn('id', $hairConcernIds)->update(['target' => CareTarget::HAIR]);

            foreach (collect($productTypes)->groupBy(fn ($type) => $type, true) as $type => $ids) {
                foreach (array_chunk($ids->keys()->all(), 500) as $chunk) {
                    Product::query()->whereIn('id', $chunk)->update(['product_type' => $type]);
                }
            }

            if ($fix) {
                foreach ($fixes as $f) {
                    if ($f['remove_types']) {
                        DB::table('product_skin_types')->where('product_id', $f['id'])->whereIn('skin_type_id', $f['remove_types'])->delete();
                    }
                    if ($f['remove_concerns']) {
                        DB::table('product_skin_concerns')->where('product_id', $f['id'])->whereIn('skin_concern_id', $f['remove_concerns'])->delete();
                    }
                    if ($f['add_type']) {
                        DB::table('product_skin_types')->insertOrIgnore(['product_id' => $f['id'], 'skin_type_id' => $f['add_type']]);
                    }
                }
            }
        });

        $this->newLine();
        $this->info('Saved.'.($fix ? ' Product values fixed too.' : ' Product values were left as they are (run again with --fix to clean them).'));

        return self::SUCCESS;
    }

    /** @return array<int> ids that are about hair */
    private function classify(Collection $rows, string $title): array
    {
        $hair = $rows->filter(fn ($row) => $this->isHair((string) $row->name_en, (string) $row->name_ar));

        $this->newLine();
        $this->info($title.' ('.$hair->count().' of '.$rows->count().'):');
        $this->table(['id', 'name_ar', 'name_en'], $hair->map(fn ($r) => [$r->id, $r->name_ar, $r->name_en])->values()->all());

        return $hair->pluck('id')->all();
    }

    private function isHair(string $en, string $ar): bool
    {
        if (preg_match(self::NOT_HAIR_EN, $en) || $this->containsAny($ar, self::NOT_HAIR_AR)) {
            return false;
        }

        return (bool) preg_match(self::HAIR_EN, $en) || $this->containsAny($ar, self::HAIR_AR);
    }

    private function containsAny(string $text, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (mb_strpos($text, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int,string> product id => product type */
    private function productTypes(): array
    {
        $categories = Category::query()->get(['id', 'parent_id', 'name_en', 'slug'])->keyBy('id');

        $rootType = function (int $categoryId) use ($categories): string {
            $seen = [];
            $category = $categories->get($categoryId);
            while ($category && $category->parent_id && ! isset($seen[$category->id]) && $categories->has($category->parent_id)) {
                $seen[$category->id] = true;
                $category = $categories->get($category->parent_id);
            }
            $label = ($category->name_en ?? '').' '.($category->slug ?? '');

            if (preg_match(self::HAIR_ROOT, $label)) {
                return CareTarget::HAIR;
            }

            return preg_match(self::BODY_ROOT, $label) ? CareTarget::BODY : CareTarget::SKIN;
        };

        $types = [];
        foreach (Product::query()->with('categories:id')->get(['id']) as $product) {
            $roots = $product->categories->map(fn ($c) => $rootType($c->id))->unique();

            // Hair wins (a hair perfume is a hair product), then skin (a face-and-body cream is skin care).
            $types[$product->id] = match (true) {
                $roots->contains(CareTarget::HAIR) => CareTarget::HAIR,
                $roots->contains(CareTarget::SKIN) || $roots->isEmpty() => CareTarget::SKIN,
                default => CareTarget::BODY,
            };
        }

        return $types;
    }

    /** What --fix would change on each product, printed so it can be checked first. */
    private function plannedFixes(array $productTypes, array $hairTypeIds, array $hairConcernIds): array
    {
        $allSkin = SkinType::query()->where('name_en', 'like', 'all skin%')->value('id');
        $allHair = SkinType::query()->whereIn('id', $hairTypeIds)->where('name_en', 'like', 'all hair%')->value('id');

        $fixes = [];
        foreach (Product::query()->with(['skinTypes:id', 'skinConcerns:id'])->get(['id', 'name_en']) as $product) {
            $isHair = ($productTypes[$product->id] ?? CareTarget::SKIN) === CareTarget::HAIR;
            $typeIds = $product->skinTypes->pluck('id');
            $concernIds = $product->skinConcerns->pluck('id');

            $wrongTypes = $typeIds->filter(fn ($id) => in_array($id, $hairTypeIds, true) !== $isHair)->values()->all();
            $wrongConcerns = $concernIds->filter(fn ($id) => in_array($id, $hairConcernIds, true) !== $isHair)->values()->all();

            // A hair product marked "all skin types" really meant "all hair types".
            $addType = null;
            if ($isHair && $allHair && in_array($allSkin, $wrongTypes, true)
                && $typeIds->diff($wrongTypes)->isEmpty()) {
                $addType = $allHair;
            }

            if ($wrongTypes || $wrongConcerns) {
                $fixes[] = [
                    'id' => $product->id,
                    'name' => $product->name_en,
                    'type' => $isHair ? 'hair' : 'not hair',
                    'remove_types' => $wrongTypes,
                    'remove_concerns' => $wrongConcerns,
                    'add_type' => $addType,
                ];
            }
        }

        $this->newLine();
        $this->info('--fix would change '.count($fixes).' products:');
        $this->table(
            ['id', 'product', 'is', 'remove types', 'remove concerns', 'add type'],
            array_map(fn ($f) => [
                $f['id'],
                mb_strimwidth((string) $f['name'], 0, 45, '…'),
                $f['type'],
                implode(',', $f['remove_types']),
                implode(',', $f['remove_concerns']),
                $f['add_type'] ?? '',
            ], $fixes)
        );

        return $fixes;
    }
}
