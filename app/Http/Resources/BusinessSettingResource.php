<?php

// app/Http/Resources/BusinessSettingResource.php
namespace App\Http\Resources;

use App\Http\Resources\Website\WebsiteSettingResource;
use Illuminate\Http\Resources\Json\JsonResource;

class BusinessSettingResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id'          => $this->id,
            'type'        => $this->type,
            'value'       => WebsiteSettingResource::isSensitiveType($this->type) ? null : $this->value,
            'created_at'  => $this->created_at,
            'updated_at'  => $this->updated_at,
        ];
    }
}
