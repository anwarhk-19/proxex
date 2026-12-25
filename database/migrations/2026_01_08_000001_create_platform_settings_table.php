<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row. Privacy rules are not here: they have their own table and page.
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('support_email')->nullable();
            $table->string('support_phone', 20)->nullable();
            $table->string('timezone', 64)->default('Asia/Kolkata');
            $table->char('currency', 3)->default('INR');
            $table->boolean('orders_paused')->default(false);
            $table->boolean('subscription_required')->default(false);
            $table->unsignedTinyInteger('trial_days')->default(14);
            $table->unsignedTinyInteger('grace_days')->default(7);
            $table->timestamps();
        });

        DB::statement('alter table platform_settings add constraint platform_settings_single_row check (id = 1)');
        DB::table('platform_settings')->insert(['id' => 1, 'created_at' => now(), 'updated_at' => now()]);

        // For numbers across every shop. The existing indexes start with the shop.
        Schema::table('print_orders', function (Blueprint $table) {
            $table->index('submitted_at');
            $table->index('completed_at');
        });
        Schema::table('audit_logs', fn (Blueprint $table) => $table->index('created_at'));
    }

    public function down(): void
    {
        Schema::table('audit_logs', fn (Blueprint $table) => $table->dropIndex(['created_at']));
        Schema::table('print_orders', function (Blueprint $table) {
            $table->dropIndex(['submitted_at']);
            $table->dropIndex(['completed_at']);
        });
        Schema::dropIfExists('platform_settings');
    }
};
