<?php

namespace App\Http\Resources;

use App\Models\Tree;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Tree
 */
class TreeResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'specie' => $this->specie,
            'trunk_width' => $this->trunk_width,
            'location' => $this->location?->jsonSerialize(),
        ];
    }
}
