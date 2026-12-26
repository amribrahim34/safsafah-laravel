<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\GiftPage;
use App\Services\Website\Boxes\GiftPageView;
use App\Support\GiftPages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The public gift-choosing pages. */
class GiftPageController extends Controller
{
    public function index(): JsonResponse
    {
        $pages = GiftPages::ready()
            ? GiftPage::query()->active()->ordered()->get()
            : collect();

        return response()->json(['data' => $pages->map(fn (GiftPage $page) => [
            'slug' => $page->slug,
            'navLabel' => $page->nav_label,
            'sortOrder' => $page->sort_order,
            'updatedAt' => $page->updated_at,
        ])->all()]);
    }

    /** An inactive page is served only to the signed preview link the admin panel makes. */
    public function show(Request $request, string $slug, GiftPageView $view): JsonResponse
    {
        abort_unless(GiftPages::ready(), 404);

        $page = GiftPage::query()->where('slug', $slug)->firstOrFail();
        abort_unless($page->is_active || GiftPages::previewAllows($slug, $request->query('preview')), 404);

        return response()->json(['data' => $view->build($page)]);
    }
}
