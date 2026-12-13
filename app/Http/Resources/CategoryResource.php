<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name_ar' => $this->name_ar,
            'name_en' => $this->name_en,
            'slug' => $this->slug,
            // sale | donation_request | free_giveaway — drives the publish form:
            // no price for the last two; a "hide my identity" switch for donation_request.
            'kind' => $this->kind ?? 'sale',
            'icon_url' => $this->icon_path ? asset('storage/'.$this->icon_path) : null,
            'is_active' => $this->is_active,
            'children' => CategoryResource::collection($this->whenLoaded('children')),
            'attributes' => CategoryAttributeResource::collection($this->whenLoaded('attributes_')),
        ];
    }
}
