<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_sessions', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('qr_code_id');
            $table->string('reference', 20)->unique();
            // SHA-256 of the customer's token. The token itself is never stored.
            $table->char('token_hash', 64)->charset('ascii')->collation('ascii_bin')->unique();
            $table->enum('status', ['active', 'closed', 'expired', 'revoked'])->default('active');
            $table->timestamp('expires_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->unique(['shop_id', 'id']);
            $table->index(['status', 'expires_at']);
            $table->foreign(['shop_id', 'branch_id'])->references(['shop_id', 'id'])->on('shop_branches')->restrictOnDelete();
            $table->foreign(['shop_id', 'qr_code_id'])->references(['shop_id', 'id'])->on('qr_codes')->restrictOnDelete();
        });

        // Permanent business record. It must stay free of file names and customer details.
        Schema::create('print_orders', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('branch_id')->nullable();
            // Cleared when the session row is pruned; session_reference stays for display.
            $table->unsignedBigInteger('print_session_id')->nullable();
            $table->string('session_reference', 20);
            $table->string('reference', 20)->unique();
            $table->enum('status', [
                'uploaded', 'pending', 'accepted', 'printing', 'completed',
                'failed', 'cancelled', 'expired', 'deleted',
            ])->default('uploaded');
            $table->char('currency', 3);
            $table->unsignedInteger('subtotal_minor')->default(0);
            $table->unsignedInteger('service_fee_minor')->default(0);
            $table->unsignedInteger('tax_minor')->default(0);
            $table->unsignedInteger('total_minor')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->unique(['shop_id', 'id']);
            $table->index(['shop_id', 'status', 'submitted_at']);
            $table->index(['shop_id', 'completed_at']);
            $table->foreign(['shop_id', 'branch_id'])->references(['shop_id', 'id'])->on('shop_branches')->restrictOnDelete();
            $table->foreign(['shop_id', 'print_session_id'])->references(['shop_id', 'id'])->on('print_sessions')->restrictOnDelete();
        });

        // Temporary metadata of an uploaded document. The contents live encrypted on the
        // private documents disk, with every derivative in the same directory.
        Schema::create('print_files', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('print_session_id');
            $table->unsignedBigInteger('print_order_id')->nullable();
            $table->text('original_name')->nullable();
            $table->string('storage_key', 64)->nullable()->unique();
            $table->text('encryption_key')->nullable();
            $table->enum('format', ['pdf', 'jpg', 'png']);
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedSmallInteger('page_count');
            $table->enum('status', ['stored', 'deleting', 'deleted', 'deletion_failed'])->default('stored');
            // Not nullable: no document may exist without a deadline.
            $table->timestamp('expires_at');
            $table->timestamp('access_revoked_at')->nullable();
            $table->timestamp('purged_at')->nullable();
            $table->timestamps();

            $table->unique(['shop_id', 'id']);
            $table->index(['status', 'expires_at']);
            $table->foreign(['shop_id', 'print_session_id'])->references(['shop_id', 'id'])->on('print_sessions')->restrictOnDelete();
            $table->foreign(['shop_id', 'print_order_id'])->references(['shop_id', 'id'])->on('print_orders')->restrictOnDelete();
        });

        // "deleted" can only be recorded once every private detail is gone from the row.
        DB::statement("alter table print_files
            add constraint print_files_deleted_is_scrubbed check (
                status <> 'deleted' or (
                    purged_at is not null and access_revoked_at is not null
                    and original_name is null and storage_key is null and encryption_key is null
                )
            ),
            add constraint print_files_deleting_is_revoked check (
                status = 'stored' or access_revoked_at is not null
            )");

        // What was ordered, kept after the file is gone. No file names here.
        Schema::create('print_order_items', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('print_order_id');
            // Cleared when the file's metadata row is pruned.
            $table->unsignedBigInteger('print_file_id')->nullable();
            $table->unsignedSmallInteger('position');
            $table->enum('format', ['pdf', 'jpg', 'png']);
            $table->unsignedSmallInteger('page_count');
            $table->string('page_selection')->nullable();
            $table->unsignedSmallInteger('pages_to_print');
            $table->unsignedSmallInteger('copies')->default(1);
            $table->enum('paper_size', ['a4', 'a3', 'letter'])->default('a4');
            $table->enum('color_mode', ['bw', 'color'])->default('bw');
            $table->enum('orientation', ['portrait', 'landscape'])->default('portrait');
            $table->enum('sides', ['single', 'double'])->default('single');
            $table->unsignedInteger('unit_price_minor')->default(0);
            $table->unsignedInteger('amount_minor')->default(0);
            $table->timestamps();

            $table->unique(['print_order_id', 'position']);
            $table->foreign(['shop_id', 'print_order_id'])->references(['shop_id', 'id'])->on('print_orders')->restrictOnDelete();
            $table->foreign(['shop_id', 'print_file_id'])->references(['shop_id', 'id'])->on('print_files')->restrictOnDelete();
        });

        DB::statement('alter table print_order_items
            add constraint print_order_items_counts check (
                copies >= 1 and pages_to_print >= 1 and pages_to_print <= page_count
            )');

        Schema::create('print_jobs', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('print_order_id');
            $table->unsignedBigInteger('printer_id')->nullable();
            $table->foreignId('operator_id')->constrained('users')->restrictOnDelete();
            $table->enum('status', ['printing', 'completed', 'failed', 'cancelled'])->default('printing');
            $table->string('failure_reason')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->index(['shop_id', 'status']);
            $table->foreign(['shop_id', 'print_order_id'])->references(['shop_id', 'id'])->on('print_orders')->restrictOnDelete();
            $table->foreign(['shop_id', 'printer_id'])->references(['shop_id', 'id'])->on('printers')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_jobs');
        Schema::dropIfExists('print_order_items');
        Schema::dropIfExists('print_files');
        Schema::dropIfExists('print_orders');
        Schema::dropIfExists('print_sessions');
    }
};
