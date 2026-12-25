<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ads', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('kind', 10);
            $table->string('name', 100);
            // A banner has an image and a link. A network ad has code.
            $table->string('image_path')->nullable();
            $table->string('alt_text', 150)->nullable();
            $table->string('link_url', 500)->nullable();
            $table->text('code')->nullable();
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Daily totals only. Nothing about who saw or opened an ad is ever stored.
        Schema::create('ad_daily_stats', function (Blueprint $table) {
            $table->foreignId('ad_id')->constrained()->cascadeOnDelete();
            $table->date('date')->index();
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('clicks')->default(0);
            $table->primary(['ad_id', 'date']);
        });

        // One row.
        Schema::create('ad_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('google_publisher', 24)->nullable();
            $table->string('google_slot', 20)->nullable();
            $table->text('ads_txt')->nullable();
            $table->timestamps();
        });

        DB::statement('alter table ad_settings add constraint ad_settings_single_row check (id = 1)');
        DB::table('ad_settings')->insert(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_settings');
        Schema::dropIfExists('ad_daily_stats');
        Schema::dropIfExists('ads');
    }
};
