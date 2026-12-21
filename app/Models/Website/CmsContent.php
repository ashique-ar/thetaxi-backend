<?php

namespace App\Models\Website;

use App\Models\BaseModel;
use App\Models\Inquiry;
use App\Models\InquiryForm;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * CMS content model.
 *
 * @property string $id
 * @property string $cms_content_type_id
 * @property string|null $title
 * @property string $slug
 * @property string|null $author
 * @property string|null $thumbnail
 * @property string|null $body
 * @property Carbon|null $published_at
 * @property string $status
 * @property string|null $excerpt
 * @property array|null $custom_fields
 * @property string|null $featured_image
 * @property array|null $gallery_images
 * @property int $views_count
 * @property bool $is_featured
 * @property bool $allow_comments
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property string|null $meta_tags
 * @property bool $is_active
 * @property int|null $display_order
 * @property string|null $url
 * @property string|null $created_user_id
 * @property string|null $updated_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read CmsContentType $contentType
 * @property-read User|null $createdBy
 * @property-read User|null $updatedBy
 */
class CmsContent extends BaseModel
{
    protected static function booted(): void
    {
        static::saved(function (self $content): void {
            if (! $content->wasRecentlyCreated && ! $content->wasChanged(['title', 'slug', 'body', 'excerpt', 'status', 'is_active', 'published_at', 'cms_content_type_id'])) {
                return;
            }
            $wasOrIsPublished = ($content->status === 'published' && $content->is_active && $content->published_at && ! $content->published_at->isFuture())
                || ($content->getOriginal('status') === 'published' && $content->getOriginal('is_active'));
            if (! $wasOrIsPublished) return;

            $type = $content->contentType()->with('parent')->first();
            $typePath = $type?->public_path ?: 'blog';
            $baseUrl = rtrim((string) config('app.url'), '/');
            $urls = ["{$baseUrl}/{$typePath}/{$content->slug}"];
            if ($content->wasChanged('slug') && $content->getOriginal('slug')) {
                $urls[] = "{$baseUrl}/{$typePath}/{$content->getOriginal('slug')}";
            }
            if ($content->wasChanged('cms_content_type_id') && $content->getOriginal('cms_content_type_id')) {
                $oldType = CmsContentType::withInactive()->with('parent')->find($content->getOriginal('cms_content_type_id'));
                if ($oldType) $urls[] = "{$baseUrl}/{$oldType->public_path}/".($content->getOriginal('slug') ?: $content->slug);
            }
            app(\App\Services\IndexNowService::class)->submit(...$urls);
        });

        static::deleted(function (self $content): void {
            if ($content->status === 'published' && $content->is_active) {
                $type = $content->contentType()->with('parent')->first();
                $typePath = $type?->public_path ?: 'blog';
                app(\App\Services\IndexNowService::class)->submit(rtrim((string) config('app.url'), '/') . "/{$typePath}/{$content->slug}");
            }
        });
    }

    /**
     * Decode HTML that was pasted or saved as entities so rich CMS content renders as markup.
     */
    public static function normalizeBodyHtml(?string $body): ?string
    {
        if ($body === null || $body === '') {
            return $body;
        }

        $decoded = html_entity_decode($body, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        if ($decoded !== $body && self::containsEncodedHtmlTag($body) && self::containsHtmlTag($decoded)) {
            $body = $decoded;
        }

        $appUrl = parse_url((string) config('app.url'));
        $host = strtolower((string) ($appUrl['host'] ?? ''));
        if ($host !== '') {
            $canonicalHost = $host;
            $alternateHost = str_starts_with($host, 'www.') ? substr($host, 4) : 'www.' . $host;
            $origin = ($appUrl['scheme'] ?? 'https') . '://' . $canonicalHost
                . (isset($appUrl['port']) ? ':' . $appUrl['port'] : '');
            $pattern = '~(\bhref\s*=\s*)(["\'])https?://' . preg_quote($alternateHost, '~')
                . '(?::\d+)?((?:[/?#][^"\']*)?)(["\'])~i';
            $body = preg_replace_callback($pattern, static fn (array $match): string =>
                $match[1] . $match[2] . $origin . $match[3] . $match[4], $body);

            // Keep visible first-party URL text in CMS content aligned with the
            // configured canonical host, even when its anchor target is already
            // normalized. This avoids displaying an alternate host to customers.
            $displayUrlPattern = '~https?://' . preg_quote($alternateHost, '~')
                . '(?::\d+)?(?=$|[/?#\s<>()\[\]{},.;!?])~i';
            $body = preg_replace($displayUrlPattern, $origin, $body);
        }

        return $body;
    }

    public function getRenderableBodyAttribute(): ?string
    {
        return self::normalizeBodyHtml($this->body);
    }

    /**
     * Return article HTML with embedded headings below the page title.
     */
    public function getPublicRenderableBodyAttribute(): ?string
    {
        $body = $this->renderable_body;
        if (!is_string($body) || $body === '') {
            return $body;
        }

        return preg_replace('/(<\/?)(h1)(?=[\s>])/i', '$1h2', $body) ?? $body;
    }

    private static function containsEncodedHtmlTag(string $value): bool
    {
        return (bool) preg_match('/&lt;\/?[a-z][a-z0-9-]*(?:\s.*?)?&gt;/i', $value);
    }

    private static function containsHtmlTag(string $value): bool
    {
        return (bool) preg_match('/<\/?[a-z][a-z0-9-]*(\s[^>]*)?>/i', $value);
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'cms_content_type_id',
        'inquiry_form_id',
        'title',
        'slug',
        'author',
        'thumbnail',
        'body',
        'published_at',
        'status',
        'excerpt',
        'custom_fields',
        'featured_image',
        'gallery_images',
        'views_count',
        'is_featured',
        'allow_comments',
        'is_ai_generated',
        'meta_title',
        'meta_description',
        'meta_tags',
        'is_active',
        'display_order',
        'url',
        'created_user_id',
        'updated_user_id',
        // Travel-specific fields
        'price',
        'price_currency',
        'duration',
        'location',
        'category',
        'difficulty_level',
        'rating',
        'reviews_count',
        'coordinates',
        'tags',
        'availability_status',
        'special_offer',
        'discount_percentage',
        // Booking fields
        'pickup_location',
        'dropoff_location',
        'service_type',
        'min_days',
        'pickup_lat',
        'pickup_lng',
        'dropoff_lat',
        'dropoff_lng',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'published_at' => 'datetime',
        'custom_fields' => 'array',
        'gallery_images' => 'array',
        'views_count' => 'integer',
        'is_featured' => 'boolean',
        'allow_comments' => 'boolean',
        'is_ai_generated' => 'boolean',
        'is_active' => 'boolean',
        'display_order' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
        // Travel-specific casts
        'price' => 'decimal:2',
        'rating' => 'decimal:1',
        'reviews_count' => 'integer',
        'coordinates' => 'array',
        'tags' => 'array',
        'special_offer' => 'boolean',
        'discount_percentage' => 'integer',
        'min_days' => 'integer',
        'pickup_lat' => 'decimal:8',
        'pickup_lng' => 'decimal:8',
        'dropoff_lat' => 'decimal:8',
        'dropoff_lng' => 'decimal:8',
    ];

    /**
     * Get the content type for this CMS content.
     */
    public function contentType(): BelongsTo
    {
        return $this->belongsTo(CmsContentType::class, 'cms_content_type_id');
    }

    public function getPublicUrlAttribute(): string
    {
        $type = $this->contentType;
        return url('/'.trim(($type?->public_path ?? 'blog'), '/').'/'.$this->slug);
    }

    public function inquiryForm(): BelongsTo
    {
        return $this->belongsTo(InquiryForm::class, 'inquiry_form_id')->withoutGlobalScope('active');
    }

    public function inquiries(): HasMany
    {
        return $this->hasMany(Inquiry::class, 'cms_content_id');
    }

    /**
     * Get the user who created this record.
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_user_id');
    }

    /**
     * Get the user who last updated this record.
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_user_id');
    }

    /**
     * Scope to get published content only.
     */
    public function scopePublished($query)
    {
        return $query->where('status', 'published')
            ->where('is_active', true)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    /**
     * Scope to get featured content.
     */
    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    /**
     * Scope to filter by content type.
     */
    public function scopeByType($query, $typeSlug)
    {
        return $query->whereHas('contentType', function ($q) use ($typeSlug) {
            $q->where('slug', $typeSlug);
        });
    }

    /**
     * Scope to filter by category.
     */
    public function scopeByCategory($query, $category)
    {
        return $query->where('category', $category);
    }

    /**
     * Scope to filter by location.
     */
    public function scopeByLocation($query, $location)
    {
        return $query->whereLikeInsensitive('location', $location);
    }

    /**
     * Scope to get content with special offers.
     */
    public function scopeSpecialOffers($query)
    {
        return $query->where('special_offer', true)
            ->where('discount_percentage', '>', 0);
    }

    /**
     * Scope to order by display_order ascending, placing null values last.
     */
    public function scopeOrderByDisplayOrder($query, ?string $table = null)
    {
        $column = ($table ?? $this->getTable()) . '.display_order';

        return $query->orderByRaw("CASE WHEN {$column} IS NULL THEN 1 ELSE 0 END ASC")
            ->orderBy($column, 'asc');
    }

    /**
     * Scope to order by rating.
     */
    public function scopeByRating($query, $order = 'desc')
    {
        return $query->orderBy('rating', $order);
    }

    /**
     * Scope to order by price.
     */
    public function scopeByPrice($query, $order = 'asc')
    {
        return $query->orderBy('price', $order);
    }

    /**
     * Get the formatted price.
     */
    public function getFormattedPriceAttribute()
    {
        if (! $this->price) {
            return null;
        }

        return $this->price_currency.' '.number_format(floor(max(0, $this->price)), 0);
    }

    /**
     * Get star rating as array.
     */
    public function getStarRatingAttribute()
    {
        $stars = [];
        for ($i = 1; $i <= 5; $i++) {
            $stars[] = $i <= $this->rating;
        }

        return $stars;
    }

    /**
     * Get tags as comma-separated string.
     */
    public function getTagsStringAttribute()
    {
        return $this->tags ? implode(', ', $this->tags) : '';
    }

    /**
     * Increment views count.
     */
    public function incrementViews()
    {
        $this->increment('views_count');
    }
}
