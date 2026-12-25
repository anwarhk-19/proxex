<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shops', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('postal_code', 20)->nullable();
            $table->char('country', 2)->default('IN');
            $table->string('timezone', 64)->default('Asia/Kolkata');
            $table->char('currency', 3)->default('INR');
            $table->string('tax_number', 32)->nullable();
            $table->string('logo_path')->nullable();
            $table->char('brand_color', 7)->nullable();
            $table->enum('status', ['pending', 'active', 'suspended'])->default('pending')->index();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // Every shop-owned table that others point to has a unique (shop_id, id).
        // Children reference that pair, so MySQL itself rejects cross-shop links.
        Schema::create('shop_branches', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('code', 20);
            $table->string('phone', 20)->nullable();
            $table->string('address')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedTinyInteger('primary_marker')->nullable()
                ->virtualAs('if(is_primary = 1 and deleted_at is null, 1, null)');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['shop_id', 'id']);
            $table->unique(['shop_id', 'code']);
            $table->unique(['shop_id', 'primary_marker']);
        });

        Schema::create('shop_employees', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('job_title')->nullable();
            $table->json('permissions');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['shop_id', 'user_id']);
            $table->foreign(['shop_id', 'branch_id'])->references(['shop_id', 'id'])->on('shop_branches')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_employees');
        Schema::dropIfExists('shop_branches');
        Schema::dropIfExists('shops');
    }
};
