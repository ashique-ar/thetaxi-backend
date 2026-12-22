<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_payment_links', function (Blueprint $table): void {
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('last_reconciled_at')->nullable()->index();
        });

        DB::table('staff_payment_links')->whereNull('expires_at')->orderBy('id')->chunkById(200, function ($links): void {
            foreach ($links as $link) {
                DB::table('staff_payment_links')->where('id', $link->id)->update([
                    'expires_at' => Carbon::parse($link->created_at)->addDays(30),
                ]);
            }
        });

        Schema::create('staff_payment_link_status_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('staff_payment_link_id')->constrained('staff_payment_links')->cascadeOnDelete();
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->string('source', 32);
            $table->string('gateway_transaction_id')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at');
            $table->index(['staff_payment_link_id', 'occurred_at']);
        });

        DB::table('staff_payment_links')->orderBy('created_at')->orderBy('id')->chunk(200, function ($links): void {
            $events = $links->map(fn ($link) => [
                'id' => (string) Str::uuid(),
                'staff_payment_link_id' => $link->id,
                'from_status' => null,
                'to_status' => $link->status,
                'source' => 'migration_backfill',
                'gateway_transaction_id' => $link->gateway_transaction_id,
                'metadata' => json_encode(['note' => 'Current status imported during lifecycle tracking rollout.']),
                'occurred_at' => $link->updated_at ?? $link->created_at,
            ])->all();

            DB::table('staff_payment_link_status_events')->insert($events);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_payment_link_status_events');
        Schema::table('staff_payment_links', function (Blueprint $table): void {
            $table->dropColumn('expires_at');
            $table->dropColumn('last_reconciled_at');
        });
    }
};
