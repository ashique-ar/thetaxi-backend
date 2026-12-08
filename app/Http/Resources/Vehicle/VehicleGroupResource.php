<?php
// app/Http/Resources/Vehicle/VehicleGroupResource.php

namespace App\Http\Resources\Vehicle;

use Illuminate\Http\Resources\Json\JsonResource;

class VehicleGroupResource extends JsonResource
{
    public function toArray($request)
    {
        if ($request->boolean('summary')) {
            return [
                'id' => $this->id,
                'grade_id' => $this->grade_id,
                'name' => $this->name,
                'description' => $this->description,
                'seo_slug' => $this->seo_slug,
                'seo_title' => $this->seo_title,
                'seo_description' => $this->seo_description,
                'seo_target_terms' => $this->seo_target_terms,
                'seo_og_image' => proxy_s3_urls($this->seo_og_image),
                'service_seo' => $this->service_seo ?? [],
                'specs' => proxy_s3_urls($this->specs),
                'images' => proxy_s3_urls($this->images),
                'thumbnail' => proxy_s3_urls($this->thumbnail),
                'is_featured' => $this->is_featured,
                'show_on_fleet_page' => (bool) $this->show_on_fleet_page,
                'passengers_count' => $this->passengers_count,
                'hand_luggages' => $this->hand_luggages,
                'air_conditioning' => $this->air_conditioning,
                'no_of_doors' => $this->no_of_doors,
                'refundable_deposit' => $this->refundable_deposit,
                'vehicle_count' => (int) ($this->vehicles_count ?? 0),
                'grade' => new VehicleGradeResource($this->whenLoaded('grade')),
                'make' => new VehicleMakeResource($this->whenLoaded('make')),
                'model' => new VehicleModelResource($this->whenLoaded('model')),
                'transmission' => new VehicleTransmissionResource($this->whenLoaded('transmission')),
                'fuel_type' => new VehicleFuelTypeResource($this->whenLoaded('fuelType')),
                'category' => new VehicleCategoryResource($this->whenLoaded('category')),
                'class' => new VehicleClassResource($this->whenLoaded('class')),
                'is_active' => $this->is_active,
            ];
        }

        return [
            'id'          => $this->id,
            'grade_id'    => $this->grade_id,
            'name'        => $this->name,
            'description' => $this->description,
            'seo_slug' => $this->seo_slug,
            'seo_title' => $this->seo_title,
            'seo_description' => $this->seo_description,
            'seo_target_terms' => $this->seo_target_terms,
            'seo_og_image' => proxy_s3_urls($this->seo_og_image),
            'service_seo' => $this->service_seo ?? [],
            'specs'       => proxy_s3_urls($this->specs),
            'images'      => proxy_s3_urls($this->images),
            'thumbnail'      => proxy_s3_urls($this->thumbnail),
            'vehicle_count'=> (int) ($this->vehicles_count ?? 0),
            'grade'       => new VehicleGradeResource($this->whenLoaded('grade')),
            'make'        => new VehicleMakeResource($this->whenLoaded('make')),
            'model'       => new VehicleModelResource($this->whenLoaded('model')),
            'transmission' => new VehicleTransmissionResource($this->whenLoaded('transmission')),
            'fuel_type'   => new VehicleFuelTypeResource($this->whenLoaded('fuelType')),
            'category'    => new VehicleCategoryResource($this->whenLoaded('category')),
            'class'       => new VehicleClassResource($this->whenLoaded('class')),
            'is_active' => $this->is_active,
            'is_featured' => $this->is_featured,
            'show_on_fleet_page' => (bool) $this->show_on_fleet_page,
            'passengers_count' => $this->passengers_count,
            'hand_luggages' => $this->hand_luggages,
            'air_conditioning' => $this->air_conditioning,
            'refundable_deposit' => $this->refundable_deposit
        ];
    }
}
