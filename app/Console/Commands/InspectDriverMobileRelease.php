<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\WebsiteSettingsService;

class InspectDriverMobileRelease extends Command
{
    protected $signature = 'driver-mobile:inspect-release {--json : Emit machine-readable JSON}';

    protected $description = 'Inspect the source driver-mobile release manifest without changing release policy';

    public function handle(): int
    {
        $settings = app(WebsiteSettingsService::class)->getDriverMobileSettings();
        $manifest = [
            'version_name' => $settings['driver_mobile_latest_version'] ?? '',
            'build_number' => $settings['driver_mobile_android_latest_build'] ?? '',
            'commit_sha' => $settings['driver_mobile_release_commit_sha'] ?? '',
            'play_track' => $settings['driver_mobile_play_track'] ?? '',
            'rollout_percentage' => $settings['driver_mobile_rollout_percentage'] ?? '',
            'release_date' => $settings['driver_mobile_release_date'] ?? '',
        ];
        $published = array_filter(array_map('trim', explode(',', (string) ($settings['driver_mobile_published_releases'] ?? ''))));
        $version = trim((string) $manifest['version_name']);
        $requiredMetadata = ['android_package_id', 'commit_sha', 'play_track', 'rollout_percentage', 'release_date'];
        $manifest['android_package_id'] = $settings['driver_mobile_android_package_id'] ?? '';
        $missing = array_values(array_filter(
            $requiredMetadata,
            fn (string $key): bool => trim((string) ($manifest[$key] ?? '')) === ''
        ));

        $report = [
            'read_only' => true,
            'android_package_id' => $settings['driver_mobile_android_package_id'] ?? null,
            'version_name' => $version,
            'build_number' => $manifest['build_number'] ?? null,
            'commit_sha' => $manifest['commit_sha'] ?? null,
            'play_track' => $manifest['play_track'] ?? null,
            'rollout_percentage' => $manifest['rollout_percentage'] ?? null,
            'release_date' => $manifest['release_date'] ?? null,
            'declared_published' => $version !== '' && in_array($version, $published, true),
            'mandatory_release_validated' => filter_var($settings['driver_mobile_mandatory_release_validated'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'missing_release_metadata' => $missing,
            'ready_to_advertise' => $version !== '' && in_array($version, $published, true) && $missing === [],
            'ready_for_mandatory_update' => $version !== ''
                && in_array($version, $published, true)
                && $missing === []
                && filter_var($settings['driver_mobile_mandatory_release_validated'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ];

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        } else {
            $this->table(['Field', 'Value'], collect($report)->map(
                fn ($value, $key) => [$key, is_array($value) ? implode(', ', $value) : json_encode($value)]
            )->values()->all());
        }

        return $report['ready_for_mandatory_update'] ? self::SUCCESS : self::FAILURE;
    }
}
