<?php

namespace App\Observers;

use App\Services\Push\PushAudience;
use Illuminate\Database\Eloquent\Model;

/**
 * Orders, addresses and beauty profiles decide which push topics a user is in
 * (buyers, region, skin/hair). When one changes, that user's devices are re-synced
 * after the response. Registered for Order, Address and BeautyProfile in AppServiceProvider.
 */
class PushAudienceObserver
{
    public function __construct(private readonly PushAudience $audience) {}

    public function saved(Model $model): void
    {
        $columns = $this->relevantColumns($model);
        if ($columns === null || $model->wasRecentlyCreated || $model->wasChanged($columns)) {
            $this->audience->userChanged($model->getAttribute('user_id'));
        }
    }

    public function deleted(Model $model): void
    {
        $this->audience->userChanged($model->getAttribute('user_id'));
    }

    /**
     * Columns whose change matters. null = always re-sync: a beauty profile save also rewrites
     * its concerns (a separate table), which a column check can't see.
     *
     * @return list<string>|null
     */
    private function relevantColumns(Model $model): ?array
    {
        return match ($model->getTable()) {
            'orders' => ['status', 'user_id'],
            'addresses' => ['name', 'details', 'latitude', 'longitude', 'user_id'],
            default => null,
        };
    }
}
