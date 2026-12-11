<?php

namespace App\Services\Website;

use App\Enums\CollaboratorStatusEnum;
use App\Models\Collaborator;
use App\Models\User;
use RuntimeException;

class CollaboratorService
{
    /**
     * Files an application for the signed-in user. Someone who was rejected may apply again;
     * anyone else already in the program cannot.
     */
    public function apply(User $user, array $data): Collaborator
    {
        $existing = $user->collaborator;

        if ($existing && $existing->status !== CollaboratorStatusEnum::REJECTED->value) {
            throw new RuntimeException(__('messages.collaborator_already_applied'));
        }

        $attributes = $data + [
            'status'      => CollaboratorStatusEnum::PENDING->value,
            'approved_at' => null,
        ];

        if ($existing) {
            $existing->update($attributes);

            return $existing->refresh();
        }

        return Collaborator::create($attributes + ['user_id' => $user->id]);
    }

    public function updateProfile(Collaborator $collaborator, array $data): Collaborator
    {
        $collaborator->update($data);

        return $collaborator->refresh();
    }
}
