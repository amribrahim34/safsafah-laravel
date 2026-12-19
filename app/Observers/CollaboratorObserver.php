<?php

namespace App\Observers;

use App\Enums\CollaboratorStatusEnum;
use App\Models\Admin;
use App\Models\Collaborator;
use App\Services\Admin\AdminNotifier;

class CollaboratorObserver
{
    public function __construct(private readonly AdminNotifier $notifier)
    {
    }

    public function created(Collaborator $collaborator): void
    {
        // An admin adding someone by hand is not an application to review.
        if ($collaborator->status === CollaboratorStatusEnum::PENDING->value
            && ! auth('sanctum')->user() instanceof Admin) {
            $this->notifier->collaboratorApplied($collaborator);
        }
    }

    /** A rejected applicant applying again. An admin moving someone back to pending is not news. */
    public function updated(Collaborator $collaborator): void
    {
        if ($collaborator->wasChanged('status')
            && $collaborator->status === CollaboratorStatusEnum::PENDING->value
            && $collaborator->getOriginal('status') === CollaboratorStatusEnum::REJECTED->value
            && ! auth('sanctum')->user() instanceof Admin) {
            $this->notifier->collaboratorApplied($collaborator);
        }
    }
}
