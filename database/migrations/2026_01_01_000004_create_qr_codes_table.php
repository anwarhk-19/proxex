<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every shop-owned table that others point to has a unique (shop_id, id).
        // Children reference that pair, so MySQL itself rejects cross-shop links.
        Schema::create('qr_codes', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            // Binary collation: the default one ignores case, which would make tokens far easier to guess.
            $table->string('token', 64)->charset('ascii')->collation('ascii_bin')->unique();
            $table->enum('status', ['active', 'revoked'])->default('active');
            $table->timestamp('revoked_at')->nullable();
            // One active code per shop.
            $table->unsignedTinyInteger('active_marker')->nullable()->virtualAs("if(status = 'active', 1, null)");
            $table->timestamps();

            $table->unique(['shop_id', 'id']);
            $table->unique(['shop_id', 'active_marker']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qr_codes');
    }
};
