<?php

namespace App\Services\Admin;

use App\Models\Box;
use App\Models\Product;
use App\Models\ProductSupplierPrice;
use App\Services\FileUploadService;
use App\Support\GiftPages;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BoxService
{
    private const RELATIONS = ['brand:id,name_ar,name_en', 'skinType:id,name_ar,name_en', 'items.product'];

    public function __construct(private readonly FileUploadService $uploads) {}

    public function all(): Collection
    {
        return Box::query()->ordered()->with(self::RELATIONS)->get();
    }

    public function find(int $id): Box
    {
        return Box::query()->with(self::RELATIONS)->findOrFail($id);
    }

    public function create(array $data): Box
    {
        return $this->save(new Box(['sort_order' => (int) Box::max('sort_order') + 1]), $data);
    }

    public function update(int $id, array $data): Box
    {
        return $this->save(Box::findOrFail($id), $data);
    }

    /** Old orders keep their own copy of the name, prices and card, so deleting a box changes none of them. */
    public function delete(int $id): void
    {
        Box::findOrFail($id)->delete();
    }

    /** @param  array<int, int>  $ids  every box, in the order to show them */
    public function reorder(array $ids): void
    {
        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $position => $id) {
                Box::whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });
    }

    /** A brand's products with the cheapest price an available supplier asks, for the box form. */
    public function brandProducts(int $brandId): Collection
    {
        $products = Product::query()->where('brand_id', $brandId)->orderBy('name_en')->get();
        $costs = $this->supplierCosts($products->pluck('id'));

        return $products->map(fn (Product $p) => [
            'id' => $p->id,
            'name_ar' => $p->name_ar,
            'name_en' => $p->name_en,
            'image' => $p->image_url,
            'price' => (float) $p->price,
            'final_price' => $p->final_price,
            'is_available' => (bool) $p->is_available,
            'supplier_cost' => $costs->get($p->id),
        ]);
    }

    /** @return Collection<int, float> product id => cheapest available supplier price */
    public function supplierCosts(Collection $productIds): Collection
    {
        return ProductSupplierPrice::query()
            ->available()
            ->whereIn('product_id', $productIds->filter()->unique())
            ->selectRaw('product_id, MIN(price) as cost')
            ->groupBy('product_id')
            ->pluck('cost', 'product_id')
            ->map(fn ($cost) => (float) $cost);
    }

    private function save(Box $box, array $data): Box
    {
        $items = $data['items'] ?? null;
        $image = $data['image'] ?? null;
        $removeImage = filter_var($data['remove_image'] ?? false, FILTER_VALIDATE_BOOLEAN);
        unset($data['items'], $data['image'], $data['remove_image']);

        if ($image) {
            $data['image'] = $this->uploads->upload($image, 'boxes', $data['name_en'] ?? $box->name_en);
        } elseif ($removeImage) {
            $data['image'] = null;
        }

        // The columns arrive with the gift pages migration; saving a box must work before it.
        if (! GiftPages::ready()) {
            $data = array_diff_key($data, array_flip(['gift_name', 'card_color', 'gift_group', 'display_steps']));
        } elseif (! empty($data['display_steps'])) {
            $data['display_steps'] = array_map(
                fn (array $step) => ['label' => $step['label'], ...GiftPages::sized($step['image'], (int) $step['height'])],
                array_values($data['display_steps']),
            );
        }

        $box->fill($data);

        if (! $box->slug) {
            $box->slug = unique_localized_slug('boxes', $box->name_en, $box->name_ar, $box->id, 'box', 'slug');
        }

        DB::transaction(function () use ($box, $items) {
            $box->save();

            if ($items !== null) {
                $box->items()->delete();
                foreach ($items as $item) {
                    $box->items()->create(['product_id' => $item['product_id'], 'quantity' => $item['quantity'] ?? 1]);
                }
            }
        });

        return $this->find($box->id);
    }
}
