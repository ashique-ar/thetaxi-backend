<?php

namespace Database\Seeders;

use App\Models\Website\CmsContent;
use App\Models\Website\CmsContentType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Imports Casons' location-grouped Things to Do guides from the reviewed workbook export. */
class CasonsContentArticlesSeeder extends Seeder
{
    private const SOURCE_KEY = 'casons_things_to_do_2026';

    public function run(): void
    {
        $this->assertCasonsInstallation();
        $articles = json_decode(file_get_contents(__DIR__.'/data/casons-things-to-do-2026.json'), true, flags: JSON_THROW_ON_ERROR);
        $root = CmsContentType::withTrashed()->firstOrNew(['slug' => 'things-to-do']);
        if ($root->trashed()) $root->restore();
        $root->title = 'Things to Do';
        $root->description = 'Activities and experiences across Sri Lanka, organised by destination.';
        $root->display_order ??= 3;
        $root->is_active = true;
        $root->save();

        $cities = collect($articles)->pluck('city')->unique()->values();
        $typeIds = [];
        DB::transaction(function () use ($articles, $cities, $root, &$typeIds): void {
            foreach ($cities as $order => $city) {
                $slug = Str::slug($city);
                $type = CmsContentType::withTrashed()->firstOrNew(['slug' => $slug]);
                if ($type->exists && $type->parent_id !== $root->id) {
                    throw new RuntimeException("CMS type slug [{$slug}] is already used outside Things to Do.");
                }
                if ($type->trashed()) $type->restore();
                $type->fill([
                    'parent_id' => $root->id,
                    'title' => $city,
                    'description' => "Things to do in {$city}, Sri Lanka: visitor guides, local experiences and practical travel advice.",
                    'display_order' => $order + 1,
                    'is_active' => true,
                    'url_prefix' => 'things-to-do/'.$slug,
                ])->save();
                $typeIds[$city] = $type->id;
            }

            $seen = [];
            foreach ($articles as $article) {
                if (!preg_match('~^things-to-do/([^/]+)/'.preg_quote($article['slug'], '~').'$~', $article['url_path'], $m)
                    || $m[1] !== Str::slug($article['city'])) {
                    throw new RuntimeException("Invalid proposed path for guide [{$article['slug']}].");
                }
                if (isset($seen[$article['slug']])) throw new RuntimeException("Duplicate article slug [{$article['slug']}].");
                $seen[$article['slug']] = true;
                $existing = CmsContent::withInactive()->withTrashed()->with('contentType')->where('slug', $article['slug'])->first();
                if ($existing && data_get($existing->custom_fields, 'casons_seo_source') !== self::SOURCE_KEY) {
                    throw new RuntimeException("CMS slug [{$article['slug']}] already belongs to content outside the Casons Things to Do import.");
                }
                $existing?->restore();
                $body = $this->markdownToHtml($article['body_markdown']);
                if (!empty($article['sources'])) {
                    $sourceItems = array_map(static fn (array $source): string => '<li><a href="'.e($source['url']).'">'.e($source['name']).'</a></li>', $article['sources']);
                    $body .= "\n<h2>Sources and further information</h2>\n<ul>".implode('', $sourceItems).'</ul>';
                }
                $customFields = array_merge($existing?->custom_fields ?? [], [
                    'casons_seo_source' => self::SOURCE_KEY,
                    'casons_seo_article_slug' => $article['slug'],
                    'cover_image_generation_prompt' => $article['cover_image_prompt'],
                    'article_layout' => 'full_width',
                    'read_time' => $this->readTime($article['body_markdown']),
                    'proposed_url_path' => $article['url_path'],
                    'city' => $article['city'],
                    'research_ids' => $article['research_ids'],
                    'research_sources' => $article['sources'] ?? [],
                    'editorial_note' => $article['editorial_note'],
                ]);
                $data = [
                    'cms_content_type_id' => $typeIds[$article['city']],
                    'title' => $article['title'], 'slug' => $article['slug'],
                    'excerpt' => $article['excerpt'], 'body' => $body,
                    'meta_title' => $article['meta_title'], 'meta_description' => $article['meta_description'],
                    'meta_tags' => $article['meta_tags'], 'custom_fields' => $customFields,
                    'author' => 'Casons Rent A Car', 'display_order' => $article['display_order'],
                    'status' => 'published', 'is_active' => true,
                    'published_at' => $existing?->published_at ?? now(),
                    'is_featured' => false, 'allow_comments' => false,
                ];
                if ($existing) $existing->fill($data)->save(); else CmsContent::create($data);
            }

        });
        $this->command?->info(sprintf('Imported %d published Casons Things to Do guides across %d destination types.', count($articles), $cities->count()));
        \Illuminate\Support\Facades\Cache::forget('homepage_complete_data:'.sha1((string) config('app.url')));
        \Illuminate\Support\Facades\Cache::forget('sitemap:'.sha1((string) config('app.url')));
        \App\Services\HomepageCmsSections::clearCache();
    }

    private function assertCasonsInstallation(): void
    {
        $host = strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST));
        $database = strtolower((string) config('database.connections.'.config('database.default').'.database'));
        if ($database !== 'casons' && $host !== 'casons.lk' && !str_ends_with($host, '.casons.lk')) {
            throw new RuntimeException('Casons Things to Do content may only be seeded against the Casons database or casons.lk host.');
        }
    }

    private function markdownToHtml(string $markdown): string
    {
        $blocks = preg_split('/\R{2,}/u', trim($markdown), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        return implode("\n", array_map(function (string $block): string {
            $block = trim($block);
            if (preg_match('/^##\s+(.+)$/u', $block, $m)) return '<h2>'.e($m[1]).'</h2>';
            $escaped = e($block);
            $escaped = preg_replace_callback('~\[([^\]]+)\]\((https?://[^\s)]+)\)~u', fn ($m) => '<a href="'.e($m[2]).'">'.e($m[1]).'</a>', $escaped);
            return '<p>'.nl2br($escaped, false).'</p>';
        }, $blocks));
    }

    private function readTime(string $body): string { return max(1, (int) ceil(str_word_count(strip_tags($body)) / 200)).' min read'; }
}
