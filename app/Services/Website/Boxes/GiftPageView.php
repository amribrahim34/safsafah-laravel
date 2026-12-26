<?php

namespace App\Services\Website\Boxes;

use App\Http\Resources\Website\BoxResource;
use App\Models\Box;
use App\Models\GiftPage;
use App\Models\Setting;
use App\Support\GiftBoxes;
use App\Support\GiftPages;
use Illuminate\Support\Collection;

/**
 * One gift page as shoppers see it: its copy and its boxes, grouped and ordered. Prices and availability are
 * the box page's own, so the two can never disagree.
 */
class GiftPageView
{
    public function build(GiftPage $page): array
    {
        $page->load(['pageBoxes.box.brand', 'pageBoxes.box.skinType', 'pageBoxes.box.items.product']);
        $packaging = GiftBoxes::settings()['packaging_price'];

        $cards = $page->pageBoxes
            ->filter(fn ($row) => $row->is_visible && $row->box?->is_active && self::groupOf($row->box) !== null)
            ->values()
            ->map(fn ($row) => $this->card($row->box, $row->line, $packaging));

        // The featured box takes the accent button. Sold out, the first box that can be bought stands in, unlabelled.
        $chosen = $cards->firstWhere('id', $page->featured_box_id);
        $labelled = (bool) ($chosen['available'] ?? false);
        $featured = $labelled ? $chosen : $cards->firstWhere('available', true);
        $cards = $cards->map(fn ($card) => [...$card, 'featured' => $card['id'] === ($featured['id'] ?? null)]);

        return [
            'slug' => $page->slug,
            'buyerGender' => $page->buyer_gender,
            'recipient' => $page->recipient,
            'navLabel' => $page->nav_label,
            'pageTitle' => $page->page_title,
            'metaDescription' => $page->meta_description,
            'headline' => $page->headline,
            'intro' => $page->intro,
            'background' => $page->background,
            'heroImages' => array_values(array_filter(array_map(GiftPages::picture(...), $page->hero_images ?? []))),
            'featuredLabel' => $labelled ? $page->featured_label : null,
            'featuredSlug' => $featured['slug'] ?? null,
            'cardHeading' => $page->card_heading,
            'cardTo' => $page->card_to,
            'cardFrom' => $page->card_from,
            'cardMessage' => $page->card_message,
            'closingHeading' => $page->closing_heading,
            'whatsappMessage' => $page->whatsapp_message,
            'wrappedImage' => GiftPages::picture(Setting::query()->first()?->gift_wrapped_image),
            'groups' => $this->groups($cards, $page->group_order ?? []),
            'updatedAt' => $page->updated_at,
        ];
    }

    /** "budget" when the box says so, otherwise its skin type; null when it has neither. */
    public static function groupOf(Box $box): ?string
    {
        if ($box->gift_group) {
            return $box->gift_group;
        }

        $skin = strtolower(strtok((string) $box->skinType?->name_en, ' ') ?: '');

        return in_array($skin, GiftPages::GROUPS, true) ? $skin : null;
    }

    private function card(Box $box, string $line, float $packaging): array
    {
        $public = BoxResource::make($box)->withPackaging($packaging)->resolve();

        return [
            'id' => $box->id,
            'slug' => $box->slug,
            'group' => self::groupOf($box),
            'name' => $box->gift_name ?: $box->name_ar,
            'line' => $line,
            'price' => $public['price'],
            'available' => $public['available'],
            'cardColor' => $box->card_color,
            'steps' => $this->steps($box),
        ];
    }

    /** The contents as the card lists them: the chosen cut-outs, or else the box's own products. */
    private function steps(Box $box): array
    {
        if ($box->display_steps) {
            return array_map(fn (array $step) => ['label' => $step['label']] + (GiftPages::picture($step) ?? []), $box->display_steps);
        }

        return $box->items
            ->filter(fn ($item) => $item->product !== null)
            ->map(fn ($item) => [
                'label' => $item->product->name_ar,
                'url' => $item->product->image_url,
                'width' => 80,
                'height' => 110,
            ])
            ->values()
            ->all();
    }

    private function groups(Collection $cards, array $order): array
    {
        $byGroup = $cards->groupBy('group');

        return collect([...$order, ...GiftPages::GROUPS])
            ->unique()
            ->filter(fn (string $key) => $byGroup->has($key))
            ->map(function (string $key) use ($byGroup) {
                // Sold-out boxes stay on show, after the ones that can be bought.
                $boxes = $byGroup[$key]->sortBy(fn (array $card) => $card['available'] ? 0 : 1)->values();

                return [
                    'key' => $key,
                    'title' => $this->title($key, $boxes),
                    'subtitle' => __("gift_pages.$key.subtitle", [], 'ar'),
                    'boxes' => $boxes->all(),
                ];
            })
            ->values()
            ->all();
    }

    private function title(string $key, Collection $boxes): string
    {
        if ($key !== 'budget') {
            return __("gift_pages.$key.title", [], 'ar');
        }

        $prices = $boxes->pluck('price')->unique();
        $format = fn (float $price) => number_format($price, fmod($price, 1) ? 2 : 0);

        return $prices->count() === 1
            ? __('gift_pages.budget.title', ['price' => $format($prices->first())], 'ar')
            : __('gift_pages.budget.title_many_prices', ['min' => $format($prices->min())], 'ar');
    }
}
