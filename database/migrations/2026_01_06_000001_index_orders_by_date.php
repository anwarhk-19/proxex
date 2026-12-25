<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // For "today's orders", which spans every status.
        Schema::table('print_orders', fn (Blueprint $table) => $table->index(['shop_id', 'submitted_at']));
    }

    public function down(): void
    {
        Schema::table('print_orders', fn (Blueprint $table) => $table->dropIndex(['shop_id', 'submitted_at']));
    }
};
