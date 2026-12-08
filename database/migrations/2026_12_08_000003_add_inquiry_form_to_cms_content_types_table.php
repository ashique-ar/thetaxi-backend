<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cms_content_types', function (Blueprint $table) {
            $table->foreignUuid('inquiry_form_id')->nullable()->after('template_config')->constrained('inquiry_forms')->nullOnDelete();
            $table->boolean('inquiry_enabled')->default(false)->after('inquiry_form_id');
        });
    }

    public function down(): void
    {
        Schema::table('cms_content_types', function (Blueprint $table) {
            $table->dropConstrainedForeignId('inquiry_form_id');
            $table->dropColumn('inquiry_enabled');
        });
    }
};
