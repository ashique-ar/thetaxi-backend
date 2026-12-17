<?php

namespace App\Models\Website;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class FAQ extends BaseModel
{
    use SoftDeletes;

    protected static function booted(): void
    {
        static::saved(function (self $faq): void {
            if (! $faq->wasRecentlyCreated && ! $faq->wasChanged(['question', 'answer', 'is_active', 'faq_category_id'])) return;
            if (! $faq->is_active && ! $faq->getOriginal('is_active')) return;
            $baseUrl = rtrim((string) config('app.url'), '/');
            $urls = [$baseUrl . '/faq'];
            if ($slug = $faq->category()->value('slug')) {
                $urls[] = $baseUrl . '/faq/category/' . $slug;
                if ($slug === 'tours' && app(\App\Services\WebsiteSettingsService::class)->getTourService(true)) {
                    $urls[] = route('tours.faqs');
                }
            }
            app(\App\Services\IndexNowService::class)->submit(...$urls);
        });

        static::deleted(function (self $faq): void {
            if (! $faq->is_active) return;
            $baseUrl = rtrim((string) config('app.url'), '/');
            $urls = [$baseUrl . '/faq'];
            if ($slug = $faq->category()->value('slug')) {
                $urls[] = $baseUrl . '/faq/category/' . $slug;
                if ($slug === 'tours' && app(\App\Services\WebsiteSettingsService::class)->getTourService(true)) {
                    $urls[] = route('tours.faqs');
                }
            }
            app(\App\Services\IndexNowService::class)->submit(...$urls);
        });
    }

    protected $table = 'faqs';

    protected $fillable = [
        'faq_category_id',
        'question',
        'answer',
        'sort_order',
        'is_featured',
        'is_active',
    ];

    protected $casts = [
        'is_featured' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(FAQCategory::class, 'faq_category_id');
    }

    public static function active()
    {
        return static::where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    public static function featured()
    {
        return static::where('is_featured', true)->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    public function scopeByCategory($query, $categoryId)
    {
        return $query->where('faq_category_id', $categoryId);
    }

    public function scopeSearch($query, $search)
    {
        $search = trim((string) $search);
        if ($search === '') {
            return $query;
        }

        if ($query->getQuery()->getConnection()->getDriverName() === 'sqlite') {
            $term = "%{$search}%";

            return $query->where(function ($matches) use ($term): void {
                $matches->where('question', 'like', $term)
                    ->orWhere('answer', 'like', $term);
            });
        }

        return $query->whereFullText(['question', 'answer'], $search);
    }
}
