<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One platform-wide row. There are intentionally no columns for shop downloads,
        // shop deletion or customer deletion: those rules are fixed and cannot be switched.
        Schema::create('privacy_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedTinyInteger('after_print_minutes');
            $table->unsignedTinyInteger('unprinted_minutes');
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        DB::statement('alter table privacy_settings
            add constraint privacy_settings_single_row check (id = 1),
            add constraint privacy_settings_after_print check (after_print_minutes in (1, 2)),
            add constraint privacy_settings_unprinted check (unprinted_minutes in (15, 30, 60))');

        // Retention must be defined from the first request on, so this is not left to a seeder.
        DB::table('privacy_settings')->insert([
            'id' => 1,
            'after_print_minutes' => 1,
            'unprinted_minutes' => 30,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('privacy_settings');
    }
};
