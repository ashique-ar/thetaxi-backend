<?php

namespace App\Models\Website;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class FAQCategory extends BaseModel
{
    use SoftDeletes;

    protected static function booted(): void
    {
        static::saved(function (self $category): void {
            if (! $category->wasRecentlyCreated && ! $category->wasChanged(['name', 'slug', 'description', 'is_active'])) return;
            if (! $category->is_active && ! $category->getOriginal('is_active')) return;
            $baseUrl = rtrim((string) config('app.url'), '/');
            $urls = [$baseUrl . '/faq'];
            if ($category->slug) $urls[] = $baseUrl . '/faq/category/' . $category->slug;
            if ($category->wasChanged('slug') && $category->getOriginal('slug')) $urls[] = $baseUrl . '/faq/category/' . $category->getOriginal('slug');
            if ($category->slug === 'tours' && app(\App\Services\WebsiteSettingsService::class)->getTourService(true)) {
                $urls[] = route('tours.faqs');
            }
            app(\App\Services\IndexNowService::class)->submit(...$urls);
        });

        static::deleted(function (self $category): void {
            $baseUrl = rtrim((string) config('app.url'), '/');
            $urls = [$baseUrl . '/faq'];
            if ($category->slug) $urls[] = $baseUrl . '/faq/category/' . $category->slug;
            if ($category->slug === 'tours' && app(\App\Services\WebsiteSettingsService::class)->getTourService(true)) {
                $urls[] = route('tours.faqs');
            }
            app(\App\Services\IndexNowService::class)->submit(...$urls);
        });
    }

    protected $table = 'faq_categories';

    protected $fillable = [
        'name',
        'slug',
        'description',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function faqs(): HasMany
    {
        return $this->hasMany(FAQ::class, 'faq_category_id');
    }

    public function activeFaqs(): HasMany
    {
        return $this->hasMany(FAQ::class, 'faq_category_id')->where('is_active', true)->orderBy('sort_order');
    }

    public static function active()
    {
        return static::where('is_active', true)->orderBy('sort_order');
    }

    public function getRouteKeyName()
    {
        return 'slug';
    }
}
