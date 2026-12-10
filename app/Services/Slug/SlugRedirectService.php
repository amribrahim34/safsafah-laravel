<?php

namespace App\Services\Slug;

use App\Models\SlugRedirect;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps the history of retired slugs and resolves them back to an entity id.
 *
 * Design rule: history stores (entity, old slug) and NEVER a destination. The caller
 * loads the entity by id and uses its current slug, so redirects are always one hop.
 */
class SlugRedirectService
{
    private static bool $tableKnown = false;

    /**
     * Remember that $oldSlug used to belong to the entity.
     */
    public function record(string $entityType, int $entityId, ?string $oldSlug, ?string $locale = null): void
    {
        $oldSlug = $oldSlug === null ? '' : trim($oldSlug);

        if ($oldSlug === '' || ! $this->tableExists()) {
            return;
        }

        SlugRedirect::query()->updateOrCreate(
            ['entity_type' => $entityType, 'old_slug' => $oldSlug],
            ['entity_id' => $entityId, 'locale' => $locale],
        );
    }

    /**
     * A slug that is live again must not also sit in history (it would redirect to itself).
     */
    public function forget(string $entityType, ?string $slug): void
    {
        $slug = $slug === null ? '' : trim($slug);

        if ($slug === '' || ! $this->tableExists()) {
            return;
        }

        SlugRedirect::query()
            ->where('entity_type', $entityType)
            ->where('old_slug', $slug)
            ->delete();
    }

    /**
     * Entity id that once owned this slug, or null.
     */
    public function resolveId(string $entityType, ?string $slug): ?int
    {
        $slug = $slug === null ? '' : trim($slug);

        if ($slug === '' || ! $this->tableExists()) {
            return null;
        }

        $id = SlugRedirect::query()
            ->where('entity_type', $entityType)
            ->where('old_slug', $slug)
            ->value('entity_id');

        return $id === null ? null : (int) $id;
    }

    /**
     * True when another entity used to own this slug, so reusing it would break that redirect.
     */
    public function isRetiredForOthers(string $entityType, string $slug, ?int $ignoreEntityId = null): bool
    {
        if (! $this->tableExists()) {
            return false;
        }

        return SlugRedirect::query()
            ->where('entity_type', $entityType)
            ->where('old_slug', $slug)
            ->when($ignoreEntityId !== null, fn ($q) => $q->where('entity_id', '!=', $ignoreEntityId))
            ->exists();
    }

    /**
     * Older migrations call the slug generator before this table exists.
     */
    private function tableExists(): bool
    {
        if (self::$tableKnown) {
            return true;
        }

        return self::$tableKnown = Schema::hasTable('slug_redirects');
    }
}
