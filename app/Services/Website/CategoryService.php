<?php

namespace App\Services\Website;

use App\Models\Category;
use App\Models\Product;
use App\Services\Slug\SlugRedirectService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CategoryService
{
    public function getTree(): Collection
    {
        $categories = Category::orderBy('id')->get();
        $grouped = $categories->groupBy('parent_id');
        $counts = $this->getSubtreeProductCounts($categories);

        foreach ($categories as $category) {
            $category->setRelation('children', $grouped->get($category->id, collect())->values());
            $category->products_count = $counts[$category->id] ?? 0;
        }

        return $grouped->get('', collect())->values();
    }

    public function getBySlug(string $slug, int $perPage = 12): array
    {
        $category = Category::where('slug', $slug)->first();

        if (! $category && ($id = app(SlugRedirectService::class)->resolveId('categories', $slug))) {
            $category = Category::find($id);
        }

        if (! $category) {
            throw (new ModelNotFoundException())->setModel(Category::class, [$slug]);
        }

        $categories = Category::orderBy('id')->get();
        $grouped = $categories->groupBy('parent_id');
        $counts = $this->getSubtreeProductCounts($categories);

        $category->products_count = $counts[$category->id] ?? 0;

        $children = $grouped->get($category->id, collect())->values()
            ->each(fn ($child) => $child->products_count = $counts[$child->id] ?? 0);

        $siblings = $grouped->get($category->parent_id ?? '', collect())
            ->where('id', '!=', $category->id)
            ->values()
            ->each(fn ($sibling) => $sibling->products_count = $counts[$sibling->id] ?? 0);

        $categoryIds = $this->collectDescendantIds($category->id, $grouped);

        $products = Product::whereHas('categories', fn ($q) => $q->whereIn('categories.id', $categoryIds))
            ->with(ProductService::catalogRelations())
            ->inStockFirst()
            ->orderBy('products.id')
            ->paginate($perPage);

        return [
            'category' => $category,
            'children' => $children,
            'siblings' => $siblings,
            'products' => $products,
        ];
    }

    public static function attachSubtreeCounts(Collection $categories): void
    {
        if ($categories->isEmpty()) {
            return;
        }

        $all = Category::select('id', 'parent_id')->get();
        $counts = (new self)->getSubtreeProductCounts($all);

        foreach ($categories as $category) {
            $category->products_count = $counts[$category->id] ?? 0;
        }
    }

    private function collectDescendantIds(int $categoryId, Collection $grouped): array
    {
        $ids = [];
        $queue = [$categoryId];

        while (! empty($queue)) {
            $current = array_shift($queue);
            if (in_array($current, $ids, true)) {
                continue;
            }
            $ids[] = $current;

            foreach ($grouped->get($current, collect()) as $child) {
                $queue[] = $child->id;
            }
        }

        return $ids;
    }

    private function getSubtreeProductCounts(Collection $categories): array
    {
        $grouped = $categories->groupBy('parent_id');
        $directProducts = DB::table('category_product')
            ->get(['category_id', 'product_id'])
            ->groupBy('category_id');

        $counts = [];
        foreach ($categories as $category) {
            $subtreeIds = $this->collectDescendantIds($category->id, $grouped);
            $productIds = [];

            foreach ($subtreeIds as $id) {
                foreach ($directProducts->get($id, collect()) as $row) {
                    $productIds[$row->product_id] = true;
                }
            }

            $counts[$category->id] = count($productIds);
        }

        return $counts;
    }
}
