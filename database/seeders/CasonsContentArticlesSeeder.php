<?php

namespace Database\Seeders;

use App\Models\Website\CmsContent;
use App\Models\Website\CmsContentType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Imports the Casons content pack as categorized CMS drafts.
 *
 * Run explicitly on the Casons installation with:
 * php artisan db:seed --class=Database\\Seeders\\CasonsContentArticlesSeeder
 */
class CasonsContentArticlesSeeder extends Seeder
{
    private const SOURCE_KEY = 'casons_50_article_content_pack';

    public function run(): void
    {
        $this->assertCasonsInstallation();

        $articles = json_decode(
            file_get_contents(__DIR__.'/data/casons-seo-articles.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $categoryIds = $this->resolveCategories($articles);

        DB::transaction(function () use ($articles, $categoryIds): void {
            foreach ($articles as $index => $article) {
                $existing = CmsContent::withInactive()->withTrashed()->where('slug', $article['slug'])->first();
                $publishedAt = $existing?->published_at ?? now();
                $customFields = array_merge($existing?->custom_fields ?? [], [
                    'casons_seo_source' => self::SOURCE_KEY,
                    'casons_seo_article_slug' => $article['slug'],
                    'cover_image_generation_prompt' => $article['cover_image_prompt'],
                    'article_layout' => 'full_width',
                    'read_time' => $this->readTime($article['body_markdown']),
                ]);

                $content = [
                    // The CMS category is the selected cms_content_types row.
                    'cms_content_type_id' => $categoryIds[$article['category']],
                    'title' => $article['title'],
                    'slug' => $article['slug'],
                    'excerpt' => $article['excerpt'],
                    'body' => $this->markdownToHtml($article['body_markdown']),
                    'meta_title' => $article['meta_title'],
                    'meta_description' => $article['meta_description'],
                    'meta_tags' => $article['meta_tags'],
                    'custom_fields' => $customFields,
                    'author' => 'Casons Rent A Car',
                    // Use the current top display-order bucket. The CMS list sorts
                    // display_order before publish date, so higher numbers hide
                    // newly published imports behind older order-0 content.
                    'display_order' => 0,
                    'status' => 'published',
                    'is_active' => true,
                    'published_at' => $publishedAt,
                ];

                if ($existing && data_get($existing->custom_fields, 'casons_seo_source') !== self::SOURCE_KEY) {
                    throw new RuntimeException("CMS slug [{$article['slug']}] already belongs to content outside this Casons article pack.");
                }

                if ($existing?->trashed()) {
                    $existing->restore();
                }

                if ($existing) {
                    $existing->fill($content)->save();
                } else {
                    CmsContent::create($content + [
                        'is_featured' => false,
                        'allow_comments' => false,
                    ]);
                }
            }
        });

        $this->command?->info(sprintf('Imported %d published Casons articles.', count($articles)));
    }

    private function assertCasonsInstallation(): void
    {
        $host = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $database = strtolower((string) config('database.connections.'.config('database.default').'.database'));
        if ($database !== 'casons' && $host !== 'casons.lk' && ! str_ends_with($host, '.casons.lk')) {
            throw new RuntimeException('Casons article content may only be seeded against the Casons database or casons.lk host.');
        }
    }

    /** @return array<string, string> */
    private function resolveCategories(array $articles): array
    {
        $labels = array_values(array_unique(array_column($articles, 'category')));
        $categoryIds = [];

        foreach ($labels as $label) {
            $matches = CmsContentType::query()
                ->whereRaw('LOWER(TRIM(title)) = ?', [Str::lower(trim($label))])
                ->where('is_active', true)
                ->get();

            if ($matches->count() !== 1) {
                throw new RuntimeException("Expected one active CMS content type titled [{$label}], found {$matches->count()}. No article rows were imported.");
            }

            $categoryIds[$label] = $matches->first()->id;
        }

        return $categoryIds;
    }

    private function markdownToHtml(string $markdown): string
    {
        $blocks = preg_split('/\R{2,}/u', trim($markdown), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode("\n", array_map(function (string $block): string {
            $block = trim($block);
            if (preg_match('/^##\s+(.+)$/u', $block, $matches)) {
                return '<h2>'.e($matches[1]).'</h2>';
            }

            $escaped = e($block);
            $escaped = preg_replace_callback(
                '~https?://[^\s<]+~u',
                static fn (array $match): string => '<a href="'.e(rtrim($match[0], '.,!?;:')).'">'.e($match[0]).'</a>',
                $escaped,
            );

            return '<p>'.nl2br($escaped, false).'</p>';
        }, $blocks));
    }

    private function readTime(string $body): string
    {
        $words = str_word_count(strip_tags($body));

        return max(1, (int) ceil($words / 200)).' min read';
    }
}
