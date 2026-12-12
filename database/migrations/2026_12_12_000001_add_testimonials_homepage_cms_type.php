<?php

use App\Models\Website\CmsContentType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cms_contents', function (Blueprint $table): void {
            if (!Schema::hasColumn('cms_contents', 'rating')) {
                $table->decimal('rating', 2, 1)->nullable();
            }
            if (!Schema::hasColumn('cms_contents', 'location')) {
                $table->string('location')->nullable();
            }
        });

        CmsContentType::withoutEvents(function (): void {
            $type = CmsContentType::withTrashed()->firstOrNew(['slug' => 'testimonials']);
            if ($type->trashed()) {
                $type->restore();
            }

            $type->title = $type->title ?: 'Testimonials';
            $type->description = $type->description ?: 'Client reviews with the reviewer name, review text, and portrait.';
            $type->display_order ??= 6;
            $type->is_active ??= true;
            $type->save();
        });
    }

    public function down(): void
    {
        // Preserve review content if this migration is rolled back.
    }
};
