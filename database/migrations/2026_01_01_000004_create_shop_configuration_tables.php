<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('printers', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('name');
            $table->string('model')->nullable();
            $table->string('location')->nullable();
            $table->boolean('supports_color')->default(false);
            $table->boolean('supports_duplex')->default(false);
            $table->json('paper_sizes');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['shop_id', 'id']);
            $table->foreign(['shop_id', 'branch_id'])->references(['shop_id', 'id'])->on('shop_branches')->restrictOnDelete();
        });

        Schema::create('qr_codes', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            // Binary collation: the default one ignores case, which would make tokens far easier to guess.
            $table->string('token', 64)->charset('ascii')->collation('ascii_bin')->unique();
            $table->enum('status', ['active', 'revoked'])->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedBigInteger('scan_count')->default(0);
            $table->timestamp('last_scanned_at')->nullable();
            // One active code per shop, plus one per branch. 0 stands for the whole shop.
            $table->unsignedBigInteger('active_slot')->nullable()
                ->virtualAs("if(status = 'active', coalesce(branch_id, 0), null)");
            $table->timestamps();

            $table->unique(['shop_id', 'id']);
            $table->unique(['shop_id', 'active_slot']);
            $table->foreign(['shop_id', 'branch_id'])->references(['shop_id', 'id'])->on('shop_branches')->restrictOnDelete();
        });

        Schema::create('print_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->unique()->constrained()->restrictOnDelete();
            $table->boolean('accepts_orders')->default(true);
            $table->boolean('accepts_cash')->default(true);
            $table->boolean('accepts_upi')->default(false);
            $table->boolean('accepts_online')->default(false);
            $table->string('upi_id')->nullable();
            $table->unsignedInteger('minimum_order_minor')->default(0);
            $table->unsignedInteger('service_fee_minor')->default(0);
            $table->unsignedSmallInteger('tax_rate_bps')->default(0);
            $table->unsignedSmallInteger('max_copies')->default(100);
            $table->string('customer_message', 500)->nullable();
            $table->timestamps();
        });

        // Money is always an integer number of minor units (paise).
        Schema::create('print_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->enum('paper_size', ['a4', 'a3', 'letter']);
            $table->enum('color_mode', ['bw', 'color']);
            $table->enum('sides', ['single', 'double']);
            $table->unsignedInteger('price_per_page_minor');
            $table->boolean('is_available')->default(true);
            $table->timestamps();

            $table->unique(['shop_id', 'paper_size', 'color_mode', 'sides']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_prices');
        Schema::dropIfExists('print_settings');
        Schema::dropIfExists('qr_codes');
        Schema::dropIfExists('printers');
    }
};
