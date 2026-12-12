<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PushNotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'body' => $this->body,
            'image_url' => $this->image_url,
            'link' => $this->link,
            'target_type' => $this->target_type,
            'topic' => $this->topic,
            'topics' => $this->topics,
            'condition' => $this->condition,
            'user' => $this->whenLoaded('user', fn () => $this->user ? [
                'id' => $this->user->id,
                'name' => $this->user->name,
                'mobile' => $this->user->mobile,
            ] : null),
            'user_id' => $this->user_id,
            'admin' => $this->whenLoaded('admin', fn () => $this->admin?->name),
            'audience_estimate' => $this->audience_estimate,
            'status' => $this->status,
            'success_count' => $this->success_count,
            'failure_count' => $this->failure_count,
            'error' => $this->error,
            'sent_at' => $this->sent_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
