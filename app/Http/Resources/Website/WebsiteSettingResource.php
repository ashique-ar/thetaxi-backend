<?php
// app/Http/Resources/Website/WebsiteSettingResource.php
namespace App\Http\Resources\Website;

use Illuminate\Http\Resources\Json\JsonResource;

class WebsiteSettingResource extends JsonResource
{
    public static function isSensitiveType(?string $type): bool
    {
        // This key is intentionally sent to browsers by the public Maps API.
        if ($type === 'google_maps_browser_api_key') {
            return false;
        }

        return is_string($type) && preg_match(
            '/(?:^|[._-])(?:password|passwd|secret(?:[_-]?key)?|token|api[_-]?key|private[_-]?key|username|user[_-]?name)$/i',
            $type,
        ) === 1;
    }

    public static function redactSensitiveValues(array $settings): array
    {
        foreach ($settings as $key => $value) {
            if (self::isSensitiveType((string) $key)) {
                $settings[$key] = null;
            } elseif (is_array($value)) {
                $settings[$key] = self::redactSensitiveValues($value);
            }
        }

        return $settings;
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
