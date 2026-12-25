<?php

namespace Database\Seeders;

use App\Models\Box;
use App\Models\Brand;
use App\Models\Product;
use App\Models\SkinType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The starter gift boxes, all inactive. Safe to run again: a box that already exists (by slug) is left as it is.
 * It only reads products. A box whose products are not each found exactly once is skipped and reported.
 *
 *     php artisan db:seed --class=GiftBoxSeeder --force
 */
class GiftBoxSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->seed() as $line) {
            $this->command?->line($line);
        }
    }

    /** @return array<int, string> one line per box */
    public function seed(): array
    {
        $report = [];

        foreach (self::boxes() as $order => $spec) {
            if (Box::query()->where('slug', $spec['slug'])->exists()) {
                $report[] = "exists  {$spec['slug']}";

                continue;
            }

            [$brand, $products, $problems] = $this->match($spec);

            $skinType = null;
            if ($spec['skin'] !== null) {
                $skinType = SkinType::query()->whereRaw('LOWER(name_en) = ?', [strtolower($spec['skin'])])->first();
                if (! $skinType) {
                    $problems[] = "skin type \"{$spec['skin']}\" not found";
                }
            }

            if ($problems !== []) {
                $report[] = "SKIPPED {$spec['slug']}: ".implode('; ', $problems);

                continue;
            }

            DB::transaction(function () use ($spec, $brand, $skinType, $products, $order) {
                $box = Box::create([
                    'name_ar' => $spec['name_ar'],
                    'name_en' => $spec['name_en'],
                    'slug' => $spec['slug'],
                    'description_ar' => $spec['description_ar'],
                    'description_en' => $spec['description_en'],
                    'brand_id' => $brand->id,
                    'skin_type_id' => $skinType?->id,
                    'is_active' => false,
                    'sort_order' => $order + 1,
                ]);

                foreach ($products as $product) {
                    $box->items()->create(['product_id' => $product->id, 'quantity' => 1]);
                }
            });

            $report[] = "created {$spec['slug']}: ".$products->map(fn (Product $p) => "#{$p->id} {$p->name_en} ({$p->price})")->implode(' | ');
        }

        return $report;
    }

    /** @return array{0: ?Brand, 1: Collection<int, Product>, 2: array<int, string>} */
    private function match(array $spec): array
    {
        $brandIds = Brand::query()->whereRaw('LOWER(name_en) = ?', [strtolower($spec['brand'])])->pluck('id');
        $brandProducts = Product::query()->whereIn('brand_id', $brandIds)->get();
        $products = collect();
        $problems = [];

        foreach ($spec['items'] as $label => [$pattern, $listedPrice]) {
            $found = $brandProducts->filter(fn (Product $p) => preg_match($pattern, trim((string) $p->name_en)) === 1)->values();

            if ($found->count() !== 1) {
                $problems[] = "{$label}: ".($found->isEmpty() ? 'not found' : 'matches '.$found->pluck('id')->implode(', '));

                continue;
            }

            $products->push($found->first());
        }

        $brand = $products->isNotEmpty() ? Brand::find($products->first()->brand_id) : null;

        return [$brand, $products, $problems];
    }

    /** Prices are what the website showed on 26 Dec 2026, only there to check a match by eye. */
    private static function boxes(): array
    {
        $amLotion = ['/AM SPF ?25\b.*\b52 ?ml$/i', 590];

        return [
            [
                'slug' => 'cerave-oily-skin', 'brand' => 'CeraVe', 'skin' => 'Oily Skin',
                'name_ar' => 'بوكس سيرافي للبشرة الدهنية', 'name_en' => 'CeraVe box for oily skin',
                'description_ar' => 'غسول رغوي، وجل كريم للتحكم في الزيوت، ولوشن نهاري بمعامل حماية SPF 25.',
                'description_en' => 'A foaming cleanser, an oil control gel-cream and a morning lotion with SPF 25.',
                'items' => [
                    'Foaming cleanser 236ml' => ['/Foaming Cleanser\b.*\b236 ?ml$/i', 620],
                    'Oil control gel-cream 52ml' => ['/Oil Control.*Gel-?Cream\b.*\b52 ?ml$/i', 660],
                    'AM lotion SPF 25 52ml' => $amLotion,
                ],
            ],
            [
                'slug' => 'cerave-dry-skin', 'brand' => 'CeraVe', 'skin' => 'Dry Skin',
                'name_ar' => 'بوكس سيرافي للبشرة الجافة', 'name_en' => 'CeraVe box for dry skin',
                'description_ar' => 'غسول مرطب، ولوشن ترطيب، ولوشن نهاري بمعامل حماية SPF 25.',
                'description_en' => 'A hydrating cleanser, a moisturising lotion and a morning lotion with SPF 25.',
                'items' => [
                    'Hydrating cleanser 236ml' => ['/Hydrating Cleanser\b.*\b236 ?ml$/i', 620],
                    'Moisturising lotion 236ml' => ['/^CeraVe Moisturi[sz]ing Lotion\b.*\b236 ?ml$/i', 640],
                    'AM lotion SPF 25 52ml' => $amLotion,
                ],
            ],
            [
                'slug' => 'cosrx-oily-skin', 'brand' => 'COSRX', 'skin' => 'Oily Skin',
                'name_ar' => 'بوكس كوزركس للبشرة الدهنية', 'name_en' => 'COSRX box for oily skin',
                'description_ar' => 'غسول صباحي، ولوشن بعصارة البتولا، وصن سكرين خفيف.',
                'description_en' => 'A morning cleanser, a birch sap lotion and a light sunscreen.',
                'items' => [
                    'Low pH Good Morning cleanser 150ml' => ['/Low pH Good Morning.*Cleanser\b.*\b150 ?ml$/i', 999],
                    'Birch sap lotion 100ml' => ['/Birch Sap\b.*\b100 ?ml\b|Lotion.*Birch.*100 ?ml/i', 1262],
                    'Ultra-light invisible sunscreen 50ml' => ['/Ultra-?Light Invisible Sunscreen\b.*\b50 ?ml$/i', 799],
                ],
            ],
            [
                'slug' => 'axis-y-combination-skin', 'brand' => 'AXIS-Y', 'skin' => 'Combination Skin',
                'name_ar' => 'بوكس أكسيس واي للبشرة المختلطة', 'name_en' => 'AXIS-Y box for combination skin',
                'description_ar' => 'غسول جل بالكينوا، وكريم مزدوج للوش، وصن سكرين فيزيائي.',
                'description_en' => 'A quinoa gel cleanser, a two-part face cream and a physical sunscreen.',
                'items' => [
                    'Quinoa gel cleanser 180ml' => ['/Quinoa.*Gel Cleanser\b.*\b180 ?ml$/i', 990],
                    'Cera-Heart My Type Duo cream 60ml' => ['/Cera-?Heart My Type Duo Cream\b.*\b60 ?ml\b/i', 885],
                    'Physical sunscreen SPF50+' => ['/Physical Sunscreen/i', 990],
                ],
            ],
            [
                'slug' => 'beauty-of-joseon-normal-skin', 'brand' => 'Beauty of Joseon', 'skin' => 'Normal Skin',
                'name_ar' => 'بوكس بيوتي أوف جوسون للبشرة العادية', 'name_en' => 'Beauty of Joseon box for normal skin',
                'description_ar' => 'غسول البرقوق الأخضر، وكريم داينستي، وصن سكرين بالأرز والبروبيوتيك.',
                'description_en' => 'A green plum cleanser, the Dynasty cream and a rice and probiotics sunscreen.',
                'items' => [
                    'Green plum cleanser 100ml' => ['/Green Plum.*Cleanser\b.*\b100 ?ml$/i', 888],
                    'Dynasty cream 50ml' => ['/Dynasty Cream\b.*\b50 ?ml$/i', 1199],
                    'Rice + probiotics sunscreen 50ml' => ['/Relief Sun\s*:? Rice \+ Probiotics\b.*\b50 ?ml$/i', 800],
                ],
            ],
            [
                'slug' => 'cosrx-snail-kit-dry-skin', 'brand' => 'COSRX', 'skin' => 'Dry Skin',
                'name_ar' => 'بوكس كوزركس الحلزون ٤ خطوات', 'name_en' => 'COSRX All About Snail box',
                'description_ar' => 'طقم كوزركس الحلزون الجاهز، ٤ خطوات.',
                'description_en' => 'The ready COSRX All About Snail kit, four steps.',
                'items' => ['All About Snail kit (4 steps)' => ['/All About Snail Kit/i', 1399]],
            ],
            [
                'slug' => 'skin1004-centella-travel-kit', 'brand' => 'Skin1004', 'skin' => null,
                'name_ar' => 'بوكس سكين ١٠٠٤ سنتيلا للسفر', 'name_en' => 'SKIN1004 Centella travel box',
                'description_ar' => 'طقم سنتيلا مدغشقر الجاهز بأحجام السفر.',
                'description_en' => 'The ready Madagascar Centella kit in travel sizes.',
                'items' => ['Centella travel kit' => ['/Madagascar Centella Travel Kit$/i', 1399]],
            ],
        ];
    }
}
