<?php

namespace Database\Seeders;

use App\Models\Box;
use App\Models\GiftPage;
use App\Support\GiftPages;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The starting content of the gift pages, all inactive. Safe to run again: a page that exists (by slug) and a
 * box that already has any gift-page detail are left exactly as the admin panel has them. It never writes a
 * price and never creates or changes a product.
 *
 *     php artisan db:seed --class=GiftPageSeeder --force
 */
class GiftPageSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->seed() as $line) {
            $this->command?->line($line);
        }
    }

    /** @return array<int, string> what was done, one line each */
    public function seed(): array
    {
        $data = json_decode(file_get_contents(__DIR__.'/data/gift_pages.json'), true, flags: JSON_THROW_ON_ERROR);
        $boxes = Box::query()->whereIn('slug', array_column($data['boxes'], 'slug'))->get()->keyBy('slug');
        $report = [];

        foreach ($data['boxes'] as $spec) {
            $box = $boxes->get($spec['slug']);

            if (! $box) {
                $report[] = "MISSING box {$spec['slug']}";

                continue;
            }

            if ($box->gift_name !== null || $box->card_color !== null || $box->gift_group !== null || $box->display_steps !== null) {
                $report[] = "kept    box {$spec['slug']}";

                continue;
            }

            $box->update([
                'gift_name' => $spec['gift_name'],
                'card_color' => $spec['card_color'],
                'gift_group' => $spec['group'] === 'budget' ? 'budget' : null,
                'display_steps' => array_map(fn (array $step) => [
                    'label' => $step['short_label'],
                    ...$this->picture($step['image'], $step['display_height']),
                ], $spec['steps']),
            ]);
            $report[] = "filled  box {$spec['slug']}";
        }

        foreach ($data['pages'] as $spec) {
            if (GiftPage::query()->where('slug', $spec['slug'])->exists()) {
                $report[] = "exists  page {$spec['slug']}";

                continue;
            }

            DB::transaction(function () use ($spec, $boxes) {
                $page = GiftPage::create([
                    ...collect($spec)->except(['boxes', 'hero_products', 'featured_box'])->all(),
                    'is_active' => false,
                    'hero_images' => array_map(fn (array $hero) => $this->picture($hero['image'], $hero['height']), $spec['hero_products']),
                    'featured_box_id' => $boxes->get($spec['featured_box'])?->id,
                ]);

                foreach ($spec['boxes'] as $position => $row) {
                    if ($box = $boxes->get($row['slug'])) {
                        $page->pageBoxes()->create(['box_id' => $box->id, 'line' => $row['line'], 'sort_order' => $position + 1]);
                    }
                }
            });
            $report[] = "created page {$spec['slug']}";
        }

        return $report;
    }

    /** Copies a cut-out to the public disk once. */
    private function picture(string $file, int $height): array
    {
        $path = GiftPages::FOLDER.'/products/'.$file;

        if (! Storage::disk('public')->exists($path)) {
            Storage::disk('public')->put($path, file_get_contents(__DIR__.'/data/gift-products/'.$file));
        }

        return GiftPages::sized($path, $height);
    }
}
