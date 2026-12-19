<?php

namespace App\Observers;

use App\Models\CollaboratorCommission;
use App\Models\CollaboratorPayout;
use App\Models\Shipment;
use App\Services\Admin\Accounting\SalesPostingService;
use Illuminate\Database\Eloquent\Model;

/**
 * Keeps the ledger in step with shipments, collaborator commissions and payouts. Orders are handled by
 * {@see OrderObserver}. Posting never throws into the caller, see {@see SalesPostingService::safely()}.
 */
class AccountingPostingObserver
{
    public function __construct(private readonly SalesPostingService $posting)
    {
    }

    public function created(Model $model): void
    {
        if ($model instanceof CollaboratorPayout) {
            $this->posting->payoutCreated($model);
        }
    }

    public function updated(Model $model): void
    {
        if ($model instanceof Shipment && $model->wasChanged('status')) {
            $this->posting->shipmentChanged($model);
        }

        if ($model instanceof CollaboratorCommission && $model->wasChanged('status')) {
            $this->posting->commissionChanged($model, (string) $model->getOriginal('status'));
        }
    }
}
