<?php

namespace App\Services\Website;

use App\Models\ActiveIngredient;
use App\Models\BeautyProfile;
use App\Models\SkinConcern;
use App\Models\SkinType;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class BeautyProfileService
{
    public function storeProfile(array $data, ?User $user = null)
    {
        $user = $user ?? auth()->user();

        if (! $user) {
            throw new \RuntimeException('Authenticated user is required to store a beauty profile.');
        }

        // A skin quiz and a hair quiz each save their own half of the profile, so only the
        // fields that were actually sent are changed. The other half is kept as it was.
        $attributes = [];
        if (array_key_exists('skinTypeId', $data)) {
            $attributes['skin_type_id'] = $data['skinTypeId'];
        }
        if (array_key_exists('hairTypeId', $data)) {
            $attributes['hair_type_id'] = $data['hairTypeId'];
        }
        if (array_key_exists('allergies', $data)) {
            $attributes['allergies'] = $data['allergies'];
        }

        $profile = BeautyProfile::updateOrCreate(['user_id' => $user->id], $attributes);

        $groups = [
            'skinConcernIds' => 'skin_concern',
            'hairConcernIds' => 'hair_concern',
            'preferredIngredientIds' => 'preferred_ingredient',
            'avoidedIngredientIds' => 'avoided_ingredient',
        ];

        // Ingredients are shared by both quizzes, so they are replaced whenever either quiz is saved.
        $replaced = array_values(array_filter(
            $groups,
            fn ($type, $key) => array_key_exists($key, $data)
                || in_array($type, ['preferred_ingredient', 'avoided_ingredient'], true),
            ARRAY_FILTER_USE_BOTH
        ));

        DB::table('beauty_profile_relations')
            ->where('user_id', $user->id)
            ->whereIn('relation_type', $replaced)
            ->delete();

        $relations = [];
        $now = now();

        foreach (['skinConcernIds' => 'skin_concern', 'hairConcernIds' => 'hair_concern'] as $key => $type) {
            foreach ($data[$key] ?? [] as $id) {
                $relations[] = [
                    'user_id' => $user->id,
                    'related_id' => $id,
                    'relation_type' => $type,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if (isset($data['preferredIngredientIds'])) {
            foreach ($data['preferredIngredientIds'] as $id) {
                $relations[] = [
                    'user_id' => $user->id,
                    'related_id' => $id,
                    'relation_type' => 'preferred_ingredient',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if (isset($data['avoidedIngredientIds'])) {
            foreach ($data['avoidedIngredientIds'] as $id) {
                $relations[] = [
                    'user_id' => $user->id,
                    'related_id' => $id,
                    'relation_type' => 'avoided_ingredient',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if (!empty($relations)) {
            DB::table('beauty_profile_relations')->insert($relations);
        }

        return $profile->load(['skinType', 'skinConcerns', 'hairType', 'hairConcerns', 'preferredIngredients', 'avoidedIngredients']);
    }

    public function getQuestionnaireOptions()
    {
        return [
            'skinTypes' => SkinType::query()->forTarget('skin')->get(),
            'skinConcerns' => SkinConcern::query()->forTarget('skin')->get(),
            'hairTypes' => SkinType::query()->forTarget('hair')->get(),
            'hairConcerns' => SkinConcern::query()->forTarget('hair')->get(),
            'activeIngredients' => ActiveIngredient::all(),
        ];
    }

    public function getProfile(?User $user = null): ?BeautyProfile
    {
        $user = $user ?? auth()->user();

        if (! $user) {
            return null;
        }

        return BeautyProfile::with(['skinType', 'skinConcerns', 'hairType', 'hairConcerns', 'preferredIngredients', 'avoidedIngredients'])
            ->where('user_id', $user->id)
            ->first();
    }
}
