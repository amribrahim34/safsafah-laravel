<?php

namespace App\Services\Admin;

use App\Models\GiftPage;
use App\Models\OrderBox;
use App\Support\GiftPages;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class GiftPageService
{
    public function all(): Collection
    {
        $orders = OrderBox::query()
            ->whereNotNull('gift_page_slug')
            ->selectRaw('gift_page_slug, COUNT(DISTINCT order_id) as total')
            ->groupBy('gift_page_slug')
            ->pluck('total', 'gift_page_slug');

        return GiftPage::query()->ordered()->get()
            ->each(fn (GiftPage $page) => $page->setAttribute('orders_count', (int) ($orders[$page->slug] ?? 0)));
    }

    public function find(int $id): GiftPage
    {
        $page = GiftPage::query()->with('pageBoxes')->findOrFail($id);
        $page->setAttribute('orders_count', OrderBox::query()->where('gift_page_slug', $page->slug)->distinct()->count('order_id'));

        return $page;
    }

    public function create(array $data): GiftPage
    {
        return $this->save(new GiftPage(['sort_order' => (int) GiftPage::max('sort_order') + 1]), $data);
    }

    public function update(int $id, array $data): GiftPage
    {
        return $this->save(GiftPage::findOrFail($id), $data);
    }

    /** Orders keep the slug they came from; deleting the page changes none of them. */
    public function delete(int $id): void
    {
        GiftPage::findOrFail($id)->delete();
    }

    /** @param  array<int, int>  $ids  every page, in the order to show them */
    public function reorder(array $ids): void
    {
        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $position => $id) {
                GiftPage::whereKey($id)->update(['sort_order' => $position + 1]);
            }
        });
    }

    private function save(GiftPage $page, array $data): GiftPage
    {
        $boxes = $data['boxes'] ?? null;
        unset($data['boxes']);

        if (array_key_exists('hero_images', $data)) {
            $data['hero_images'] = array_map(
                fn (array $picture) => GiftPages::sized($picture['image'], (int) $picture['height']),
                array_values($data['hero_images'] ?? []),
            );
        }

        DB::transaction(function () use ($page, $data, $boxes) {
            $page->fill($data)->save();

            if ($boxes !== null) {
                $page->pageBoxes()->delete();
                foreach (array_values($boxes) as $position => $box) {
                    $page->pageBoxes()->create([
                        'box_id' => $box['box_id'],
                        'line' => $box['line'],
                        'sort_order' => $position + 1,
                        'is_visible' => $box['is_visible'] ?? true,
                    ]);
                }
            }
        });

        return $this->find($page->id);
    }
}
