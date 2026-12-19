<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\Admin\Accounting\SalesPostingService;
use App\Services\Admin\AdminNotifier;
use App\Services\Collaborators\CollaboratorCommissionService;
use App\Services\PointsService;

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
    ) {
    }

    public function created(Order $order): void
    {
        $this->commissions->recordForOrder($order);
        $this->notifier->orderCreated($order);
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
        }
    }
}
