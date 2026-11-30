<?php

namespace App\Http\Controllers\Feeds;

use App\Http\Controllers\Controller;
use App\Services\Feeds\GoogleMerchantFeedService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class GoogleMerchantFeedController extends Controller
{
    public function __construct(private GoogleMerchantFeedService $feedService) {}

    /**
     * Serve the cached Google Merchant Center feed for the given locale.
     */
    public function show(Request $request, string $locale): Response
    {
        if (! in_array($locale, $this->feedService->supportedLocales(), true)) {
            throw new HttpException(404);
        }

        $format = strtolower((string) $request->query('format', 'xml'));
        if (! in_array($format, ['xml', 'tsv'], true)) {
            throw new HttpException(400, 'Unsupported feed format. Allowed formats: xml, tsv.');
        }

        $path = $this->feedService->ensureFeedExists($locale, $format);
        $mtime = filemtime($path) ?: time();
        $lastModified = Carbon::createFromTimestampUTC($mtime);

        $contentType = $format === 'tsv'
            ? 'text/tab-separated-values; charset=utf-8'
            : 'application/xml; charset=utf-8';

        $response = response('', 200, [
            'Content-Type' => $contentType,
        ]);

        $response->setLastModified($lastModified);
        $response->setPublic();

        if ($response->isNotModified($request)) {
            return $response;
        }

        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new HttpException(500, 'Unable to read generated feed file.');
        }

        return $response->setContent($contents);
    }
}
