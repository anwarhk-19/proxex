<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row that says when the deletion engine last did its work. In the database and
        // not in Redis, because it must also be right when Redis is the problem.
        Schema::create('deletion_health', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->timestamp('swept_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->unsignedInteger('leftovers_removed')->default(0);
            $table->timestamp('queue_stalled_at')->nullable();
            $table->timestamp('alerted_at')->nullable();
            $table->timestamps();
        });

        DB::statement('alter table deletion_health add constraint deletion_health_single_row check (id = 1)');
        DB::table('deletion_health')->insert(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);

        // For removing old metadata.
        Schema::table('print_files', fn (Blueprint $table) => $table->index(['status', 'purged_at']));
    }

    public function down(): void
    {
        Schema::table('print_files', fn (Blueprint $table) => $table->dropIndex(['status', 'purged_at']));
        Schema::dropIfExists('deletion_health');
    }
};
