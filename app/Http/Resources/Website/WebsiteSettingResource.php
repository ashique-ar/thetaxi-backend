<?php
// app/Http/Resources/Website/WebsiteSettingResource.php
namespace App\Http\Resources\Website;

use Illuminate\Http\Resources\Json\JsonResource;

class WebsiteSettingResource extends JsonResource
{
    public static function isSensitiveType(?string $type): bool
    {
        return in_array($type, [
            'webxpay_merchant_secret',
            'webxpay_api_username',
            'webxpay_api_password',
        ], true);
    }

    public function toArray($request)
    {
        return [
            'id'         => $this->id,
            'type'       => $this->type,
            'value'      => self::isSensitiveType($this->type) ? null : proxy_s3_urls($this->value),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
