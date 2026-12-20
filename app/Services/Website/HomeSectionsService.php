<?php

namespace App\Services\Website;

use App\Models\Brand;
use App\Models\Category;
use Illuminate\Support\Collection;

/**
 * The curated product sections of the home page, in display order.
 *
 * The website and the mobile app show the same sections. The ids, fallback names and titles live
 * here so the mobile app gets them from the backend instead of hardcoding them. Keep this list in
 * step with HOME_PRODUCT_SECTIONS in the frontend (lib/home-links.ts) and its home.json titles.
 */
class HomeSectionsService
{
    public const PRODUCTS_PER_SECTION = 6;

    /**
     * Each section is a category (with all its sub-categories) or a brand. `path` is the Arabic
     * category trail, or the brand name, used to find it if the id no longer matches.
     */
    public const SECTIONS = [
        ['key' => 'winterMoisturizers', 'kind' => 'category', 'id' => 33, 'path' => ['مستحضرات العناية بالبشرة', 'لوشن ومرطب'],
            'titleAr' => 'مرطبات الشتاء', 'titleEn' => 'Winter Moisturizers'],
        ['key' => 'sunscreen', 'kind' => 'category', 'id' => 19, 'path' => ['مستحضرات العناية بالبشرة', 'منتجات وقاية من الشمس', 'واقي شمس للوجه'],
            'titleAr' => 'واقي الشمس', 'titleEn' => 'Sunscreen'],
        ['key' => 'anua', 'kind' => 'brand', 'id' => 7, 'path' => ['أنوا'],
            'titleAr' => 'الأكثر طلباً من أنوا (Anua)', 'titleEn' => 'Most Popular from Anua'],
        ['key' => 'facialCleansers', 'kind' => 'category', 'id' => 2, 'path' => ['مستحضرات العناية بالبشرة', 'منظفات الوجه'],
            'titleAr' => 'غسولات الوجه', 'titleEn' => 'Facial Cleansers'],
        ['key' => 'toners', 'kind' => 'category', 'id' => 27, 'path' => ['مستحضرات العناية بالبشرة', 'التونر والمواد القابضة'],
            'titleAr' => 'التونر', 'titleEn' => 'Toners'],
        ['key' => 'serumsAmpoules', 'kind' => 'category', 'id' => 28, 'path' => ['مستحضرات العناية بالبشرة', 'سيروم وأمبول'],
            'titleAr' => 'السيروم والأمبول', 'titleEn' => 'Serums & Ampoules'],
        ['key' => 'hairTreatments', 'kind' => 'category', 'id' => 12, 'path' => ['العناية بالشعر', 'علاجات'],
            'titleAr' => 'ماسكات وعلاجات الشعر', 'titleEn' => 'Hair Masks & Treatments'],
        ['key' => 'advancedClinicals', 'kind' => 'brand', 'id' => 23, 'path' => ['أدفانسد كلينيكالز'],
            'titleAr' => 'منتجات أدفانسد كلينيكالز (Advanced Clinicals)', 'titleEn' => 'Advanced Clinicals Products'],
        ['key' => 'eyeCare', 'kind' => 'category', 'id' => 30, 'path' => ['مستحضرات العناية بالبشرة', 'العناية بالعيون'],
            'titleAr' => 'العناية بمنطقة العين', 'titleEn' => 'Eye Care'],
        ['key' => 'acneCare', 'kind' => 'category', 'id' => 8, 'path' => ['مستحضرات العناية بالبشرة', 'مكافحة حب الشباب'],
            'titleAr' => 'علاج الحبوب', 'titleEn' => 'Acne Care'],
        ['key' => 'skincareSets', 'kind' => 'category', 'id' => 42, 'path' => ['مستحضرات العناية بالبشرة', 'أطقم وبوكسات العناية بالبشرة'],
            'titleAr' => 'بوكسات ومجموعات العناية', 'titleEn' => 'Skincare Sets & Kits'],
        ['key' => 'bodyMoisturizers', 'kind' => 'category', 'id' => 16, 'path' => ['الاستحمام والجسم', 'مرطبات'],
            'titleAr' => 'ترطيب الجسم', 'titleEn' => 'Body Moisturizers'],
    ];

    public function __construct(private ProductService $products)
    {
    }

    /**
     * The sections that have products, in order. Each item carries the filters that reproduce it
     * in the catalog (`categoryIds` / `brandIds`) and its first products.
     *
     * @return array<int, array{key: string, kind: string, id: int, titleAr: string, titleEn: string, categoryIds: int[], brandIds: int[], products: Collection}>
     */
    public function getSections(): array
    {
        $categories = Category::select('id', 'parent_id', 'name_ar')->get();
        $brands = Brand::active()->get(['id', 'name_ar']);

        $sections = [];
        foreach (self::SECTIONS as $definition) {
            $section = $definition['kind'] === 'brand'
                ? $this->resolveBrand($definition, $brands)
                : $this->resolveCategory($definition, $categories);

            $filters = array_filter([
                'categoryIds' => $section['categoryIds'] ?: null,
                'brandIds' => $section['brandIds'] ?: null,
                'limit' => self::PRODUCTS_PER_SECTION,
            ]);
            $products = $this->products->getProducts($filters)->getCollection();

            // Like the website, an empty section is left out rather than shown as a bare title.
            if ($products->isNotEmpty()) {
                $sections[] = $section + ['products' => $products];
            }
        }

        return $sections;
    }

    private function resolveBrand(array $definition, Collection $brands): array
    {
        $name = trim($definition['path'][0]);
        $match = $brands->firstWhere('id', $definition['id'])
            ?? $brands->first(fn ($brand) => trim((string) $brand->name_ar) === $name);

        return $this->section($definition, [], [$match?->id ?? $definition['id']]);
    }

    private function resolveCategory(array $definition, Collection $categories): array
    {
        $match = $categories->firstWhere('id', $definition['id'])
            ?? $this->findByPath($categories, null, $definition['path']);

        $id = $match?->id ?? $definition['id'];

        return $this->section($definition, $match ? $this->subtreeIds($id, $categories->groupBy('parent_id')) : [$id], []);
    }

    private function section(array $definition, array $categoryIds, array $brandIds): array
    {
        return [
            'key' => $definition['key'],
            'kind' => $definition['kind'],
            'id' => $brandIds[0] ?? ($categoryIds[0] ?? $definition['id']),
            'titleAr' => $definition['titleAr'],
            'titleEn' => $definition['titleEn'],
            'categoryIds' => $categoryIds,
            'brandIds' => $brandIds,
        ];
    }

    /** Walks the Arabic names down the tree, one level per segment. */
    private function findByPath(Collection $categories, ?int $parentId, array $path): ?Category
    {
        $head = trim(array_shift($path));
        foreach ($categories->where('parent_id', $parentId) as $category) {
            if (trim((string) $category->name_ar) !== $head) {
                continue;
            }
            if ($path === []) {
                return $category;
            }
            if ($found = $this->findByPath($categories, $category->id, $path)) {
                return $found;
            }
        }

        return null;
    }

    /** The category and every category below it. */
    private function subtreeIds(int $rootId, Collection $byParent): array
    {
        $ids = [];
        $queue = [$rootId];
        while ($queue) {
            $current = array_shift($queue);
            if (in_array($current, $ids, true)) {
                continue;
            }
            $ids[] = $current;
            foreach ($byParent->get($current, collect()) as $child) {
                $queue[] = $child->id;
            }
        }

        return $ids;
    }
}
