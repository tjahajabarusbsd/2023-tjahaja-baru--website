<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Ringkasan user untuk endpoint GET /user.
 *
 * @mixin \App\Models\UserPublic
 */
class UserSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        return [
            'id' => (string) $this->id,
            'name' => (string) $this->name,
            'points' => (int) ($this->profile->total_points ?? 0),
            'life_time_points' => (int) ($this->profile->lifetime_points ?? 0),
        ];
    }
}
