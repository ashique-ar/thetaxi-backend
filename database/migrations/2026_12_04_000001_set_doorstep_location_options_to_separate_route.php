<?php

use App\Models\Service\ServiceType;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        ServiceType::query()->whereNotNull('form_config')->each(function (ServiceType $serviceType): void {
            $config = $serviceType->form_config;
            $fieldsKey = isset($config['fields']) && is_array($config['fields']) ? 'fields' : null;
            $fields = $fieldsKey ? $config[$fieldsKey] : $config;
            $changed = false;

            foreach ($fields as &$field) {
                if (($field['type'] ?? null) !== 'location') {
                    continue;
                }
                $options = $field['options'] ?? [];
                foreach ($options as &$option) {
                    if (($option['action'] ?? null) === 'google_search'
                        && str_contains(strtolower((string) ($option['label'] ?? '')), 'doorstep')
                        && ($option['route_mode'] ?? null) !== 'separate') {
                        $option['route_mode'] = 'separate';
                        $changed = true;
                    }
                }
                unset($option);
                $field['options'] = $options;
            }
            unset($field);

            if ($changed) {
                if ($fieldsKey) {
                    $config[$fieldsKey] = $fields;
                } else {
                    $config = $fields;
                }
                $serviceType->form_config = $config;
                $serviceType->save();
            }
        });
    }

    public function down(): void
    {
        // Preserve admin edits made after this migration.
    }
};
