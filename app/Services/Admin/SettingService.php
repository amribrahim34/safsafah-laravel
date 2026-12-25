<?php

namespace App\Services\Admin;

use App\Models\Setting;

class SettingService
{
    public function getSettings(): Setting
    {
        return Setting::firstOrCreate([]);
    }

    public function updateSettings(array $data): Setting
    {
        if (isset($data['mobile'])) {
            $data['mobile'] = '2' . $data['mobile'];
        }

        if (isset($data['whatsapp'])) {
            $data['whatsapp'] = '2' . $data['whatsapp'];
        }

        // The columns arrive with the gift boxes migration; saving the other settings must work before it.
        if (! \App\Support\GiftBoxes::ready()) {
            $data = array_diff_key($data, array_flip(['gift_packaging_price', 'gift_packaging_cost', 'gift_min_lead_days', 'gift_prepay_details']));
        }

        $setting = Setting::firstOrCreate([]);
        $setting->update($data);
        return $setting->fresh();
    }
}
