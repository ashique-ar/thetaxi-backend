<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicle_disposition_settlement_documents', function (Blueprint $table) {
            $table->unique('document_id', 'vehicle_disposition_settlement_doc_unique');
        });
    }

    public function down(): void
    {
        Schema::table('vehicle_disposition_settlement_documents', function (Blueprint $table) {
            $table->dropUnique('vehicle_disposition_settlement_doc_unique');
        });
    }
};
