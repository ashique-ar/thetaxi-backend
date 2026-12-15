<?php

use App\Http\Controllers\Api\Admin\PageController;
use App\Models\Page;
use App\Services\PerformanceOptimizationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

beforeEach(function (): void {
    activity()->disableLogging();
    Schema::create('pages', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('title');
        $table->string('slug')->unique();
        $table->longText('content')->nullable();
        $table->text('excerpt')->nullable();
        $table->string('featured_image')->nullable();
        $table->string('template')->default('default');
        $table->uuid('parent_id')->nullable();
        $table->string('status')->default('draft');
        $table->string('visibility')->default('public');
        $table->string('password')->nullable();
        $table->string('seo_title')->nullable();
        $table->text('seo_description')->nullable();
        $table->text('seo_keywords')->nullable();
        $table->json('custom_fields')->nullable();
        $table->integer('sort_order')->default(0);
        $table->boolean('is_homepage')->default(false);
        $table->boolean('is_in_menu')->default(false);
        $table->boolean('is_featured')->default(false);
        $table->boolean('is_active')->default(true);
        $table->integer('page_views')->default(0);
        $table->timestamp('published_at')->nullable();
        $table->uuid('created_user_id')->nullable();
        $table->uuid('updated_user_id')->nullable();
        $table->timestamps();
        $table->softDeletes();
    });
    $this->activePageId = (string) Str::uuid();
    $this->inactivePageId = (string) Str::uuid();
    DB::table('pages')->insert([
        [
            'id' => $this->activePageId, 'title' => 'Active page', 'slug' => 'active-page',
            'content' => '', 'status' => 'draft', 'visibility' => 'public', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ],
        [
            'id' => $this->inactivePageId, 'title' => 'Inactive page', 'slug' => 'inactive-page',
            'content' => '', 'status' => 'draft', 'visibility' => 'public', 'is_active' => false,
            'created_at' => now(), 'updated_at' => now(),
        ],
    ]);
});

function pageManagementController(): PageController
{
    $performance = Mockery::mock(PerformanceOptimizationService::class);
    $performance->shouldReceive('clearCache')->zeroOrMoreTimes();
    return new PageController($performance);
}

it('lists inactive pages and supports an inactive-only management filter', function (): void {
    $all = pageManagementController()->index(Request::create('/api/pages', 'GET', ['per_page' => 100]))->getData(true);
    $inactive = pageManagementController()->index(Request::create('/api/pages', 'GET', ['is_active' => false]))->getData(true);

    expect(collect($all['data'])->pluck('id')->all())->toContain($this->activePageId, $this->inactivePageId)
        ->and(collect($inactive['data'])->pluck('id')->all())->toBe([$this->inactivePageId]);
});

it('reactivates an inactive page through the normal edit endpoint', function (): void {
    $page = Page::withInactive()->findOrFail($this->inactivePageId);
    $response = pageManagementController()->update(
        Request::create('/api/pages/'.$this->inactivePageId, 'PUT', ['is_active' => true]),
        $page,
    );

    expect($response->getStatusCode())->toBe(200)
        ->and((bool) DB::table('pages')->where('id', $this->inactivePageId)->value('is_active'))->toBeTrue()
        ->and(Page::query()->whereKey($this->inactivePageId)->exists())->toBeTrue();
});
