<?php

namespace App\Services\Website;

use App\Models\Address;

class ProfileService
{
    /**
     * Create a new class instance.
     */
    public function getProfile($user)
    {
        return $user;
    }

    public function updateProfile($user, array $data)
    {
        $user->update($data);
        return $user;
    }

    public function getAddresses($user)
    {
        return Address::where('user_id', $user->id)->latest('id')->get();
    }

    public function createAddress($user, array $data): Address
    {
        return Address::create($data + ['user_id' => $user->id]);
    }

    /** An address the user does not own is reported as missing (404), never as forbidden. */
    public function findAddress($user, int|string $id): Address
    {
        return Address::where('user_id', $user->id)->findOrFail($id);
    }

    public function updateAddress($user, int|string $id, array $data): Address
    {
        $address = $this->findAddress($user, $id);
        $address->update($data);

        return $address;
    }

    public function deleteAddress($user, int|string $id): void
    {
        $this->findAddress($user, $id)->delete();
    }
}
