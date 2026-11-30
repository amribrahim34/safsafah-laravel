<?php

namespace App\Console\Commands;

use App\Services\Feeds\GoogleMerchantFeedService;
use Illuminate\Console\Command;

class GenerateGoogleMerchantFeed extends Command
{
    protected $signature = 'feeds:google-merchant {--locale= : Generate feed only for a specific locale (en or ar)}';

    protected $description = 'Generate cached Google Merchant Center product feeds for Egypt (EGP)';

    public function __construct(private GoogleMerchantFeedService $feedService)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $requestedLocale = $this->option('locale');
        $locales = $requestedLocale
            ? [(string) $requestedLocale]
            : $this->feedService->supportedLocales();

        foreach ($locales as $locale) {
            if (! in_array($locale, $this->feedService->supportedLocales(), true)) {
                $this->error("Unsupported locale [{$locale}]. Supported locales: ".implode(', ', $this->feedService->supportedLocales()));

                return self::FAILURE;
            }
        }

        foreach ($locales as $locale) {
            $stats = $this->feedService->generate($locale);
            $reasons = empty($stats['skip_reasons'])
                ? 'none'
                : collect($stats['skip_reasons'])
                    ->map(static fn (int $count, string $reason): string => "{$reason}={$count}")
                    ->implode(', ');

            $this->info(
                "[{$locale}] total={$stats['total']}, written={$stats['written']}, skipped={$stats['skipped']} (reasons: {$reasons}) -> {$stats['xml_path']}"
            );
        }

        return self::SUCCESS;
    }
}
