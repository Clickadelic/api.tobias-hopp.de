<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified_at' => $this->email_verified_at,
            'roles' => $this->getRoleNames()->values()->all(),
            'social_links' => $this->when($request->user()?->is($this->resource) ?? false, fn () => $this->social_links ?? []),
            'pending_email' => $this->when($request->user()?->is($this->resource) ?? false, fn () => $this->pending_email),
            'profile_image_url' => $this->whenLoaded('profileImage', fn () => $this->profileImage
                ? route('profile-images.show', $this->profileImage)
                : null),
        ];
    }
}
