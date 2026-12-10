<?php

namespace App\Console\Commands;

use App\Services\ResponsiveMediaVariantService;
use Illuminate\Console\Command;

class GenerateResponsiveMediaVariants extends Command
{
    protected $signature = 'media:generate-responsive-variants {--path=* : Exact media path(s) to process} {--force : Rebuild existing variants}';
    protected $description = 'Generate WebP responsive sizes for exact media paths';

    public function handle(ResponsiveMediaVariantService $variants): int
    {
        $paths = collect($this->option('path'))
            ->map(fn ($path) => $variants->sourcePath($path))
            ->filter()
            ->unique()
            ->values();

        if ($paths->isEmpty()) {
            $this->components->error('Provide one or more exact paths with --path. No media was changed.');
            return self::INVALID;
        }

        $created = 0;
        $failed = 0;

        foreach ($paths as $path) {
            $source = $variants->findSource($path);
            if (!$source) {
                $this->components->error("No active source image found: {$path}");
                $failed++;
                continue;
            }

            try {
                $count = $variants->createFromStored($source, (bool) $this->option('force'));
                $created += $count;
                $this->components->info("{$path}: generated {$count} responsive size(s).");
            } catch (\Throwable $exception) {
                $this->components->error("{$path}: {$exception->getMessage()}");
                $failed++;
            }
        }

        $this->components->info("Generated {$created} variant(s); {$failed} path(s) failed.");
        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
