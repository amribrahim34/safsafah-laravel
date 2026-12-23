<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\Admin\Accounting\SalesPostingService;
use App\Services\Admin\AdminNotifier;
use App\Services\Collaborators\CollaboratorCommissionService;
use App\Services\Crm\CrmOrderSync;
use App\Services\PointsService;
use Illuminate\Support\Facades\DB;

/**
 * Orders change status from several places (admin panel, customer cancel, payment callbacks),
 * so the collaborator commission and loyalty points follow the model itself rather than each of those paths.
 */
class OrderObserver
{
    public function __construct(
        private readonly CollaboratorCommissionService $commissions,
        private readonly PointsService $points,
        private readonly AdminNotifier $notifier,
        private readonly SalesPostingService $accounting,
        private readonly CrmOrderSync $crm,
    ) {
    }

    public function created(Order $order): void
    {
        $this->commissions->recordForOrder($order);
        $this->notifier->orderCreated($order);
        // After the commit and never fatal: following up must not cost an order.
        DB::afterCommit(fn () => rescue(fn () => $this->crm->orderCreated($order)));
    }

    public function updated(Order $order): void
    {
        if ($order->wasChanged('status')) {
            $this->commissions->syncWithOrder($order);
            // Loyalty points follow the status too: earned on COMPLETED, undone on cancel/refund/fail.
            $this->points->syncWithOrder($order);
            // The books follow too: a completed order books revenue and cost, leaving that status undoes it.
            $this->accounting->orderStatusChanged($order, (string) $order->getOriginal('status'));
            $this->notifier->orderStatusChanged($order, (string) $order->getOriginal('status'), (string) $order->status);
            DB::afterCommit(fn () => rescue(fn () => $this->crm->orderStatusChanged($order)));
        }
    }
}
