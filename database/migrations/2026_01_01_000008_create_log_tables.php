<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Proof of deletion. It outlives the file row, so it links by public id only,
        // and never holds a file name or storage path.
        Schema::create('deletion_logs', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            // Unique, so repeated deletion attempts update one record.
            $table->ulid('file_public_id')->unique();
            $table->string('order_reference', 20)->nullable()->index();
            $table->enum('trigger', [
                'customer_request', 'retention_after_print', 'unprinted_expiry',
                'order_cancelled', 'session_ended',
            ]);
            $table->enum('status', ['scheduled', 'processing', 'verified', 'failed'])->default('scheduled');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('objects_deleted')->default(0);
            $table->string('error_code', 60)->nullable();
            $table->timestamp('due_at');
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('alerted_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'due_at']);
            $table->index(['shop_id', 'created_at']);
        });

        DB::statement("alter table deletion_logs
            add constraint deletion_logs_verified_has_time check (status <> 'verified' or verified_at is not null)");

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            // Null for platform-level events.
            $table->foreignId('shop_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('actor_role', 30);
            $table->string('action', 80);
            $table->string('subject_type', 60)->nullable();
            $table->ulid('subject_public_id')->nullable();
            $table->json('details')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->timestamp('created_at');

            $table->index(['shop_id', 'created_at']);
            $table->index(['action', 'created_at']);
            $table->index(['subject_type', 'subject_public_id']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('deletion_logs');
    }
};
