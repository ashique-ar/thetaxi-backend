<?php

namespace App\Console\Commands;

use App\Models\UserMedia;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class BackfillUserMediaDimensions extends Command
{
    protected $signature = 'media:backfill-dimensions {--apply : Save dimensions for image records that are missing them}';

    protected $description = 'Read stored image sizes for media records that do not have dimensions';

    public function handle(): int
    {
        $query = $this->missingDimensionsQuery();
        $total = (clone $query)->count();
        if ($total === 0) {
            $this->components->info('No image records are missing dimensions.');

            return self::SUCCESS;
        }

        $apply = (bool) $this->option('apply');
        $checked = 0;
        $found = 0;
        $updated = 0;
        $unreadable = 0;

        $query->chunkById(100, function ($mediaItems) use ($apply, &$checked, &$found, &$updated, &$unreadable): void {
            foreach ($mediaItems as $media) {
                $checked++;

                try {
                    $bytes = Storage::disk($media->storage_type ?: 's3')->get($media->full_path);
                    $imageSize = @getimagesizefromstring($bytes);
                } catch (\Throwable) {
                    $unreadable++;
                    continue;
                }

                $width = (int) ($imageSize[0] ?? 0);
                $height = (int) ($imageSize[1] ?? 0);
                if ($width < 1 || $height < 1) {
                    $unreadable++;
                    continue;
                }

                $found++;
                if (!$apply) {
                    continue;
                }

                $updated += UserMedia::withInactive()
                    ->whereKey($media->getKey())
                    ->where(function ($query): void {
                        $query->whereNull('width')->orWhere('width', '<=', 0)
                            ->orWhereNull('height')->orWhere('height', '<=', 0);
                    })
                    ->update(['width' => $width, 'height' => $height]);
            }
        }, column: 'id');

        $this->components->info("Checked {$checked} image record(s); found dimensions for {$found}; updated {$updated}; unreadable or unsupported {$unreadable}.");

        if (!$apply) {
            $this->components->warn('Dry run only: no database values were changed. Run again with --apply to save the readable dimensions.');
        }

        return self::SUCCESS;
    }

    private function missingDimensionsQuery()
    {
        return UserMedia::withInactive()
            ->where('is_image', true)
            ->where(function ($query): void {
                $query->whereNull('width')->orWhere('width', '<=', 0)
                    ->orWhereNull('height')->orWhere('height', '<=', 0);
            })
            ->orderBy('id');
    }
}
