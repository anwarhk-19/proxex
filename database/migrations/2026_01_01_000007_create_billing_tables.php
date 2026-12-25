<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->string('description')->nullable();
            $table->enum('billing_interval', ['monthly', 'yearly']);
            $table->unsignedInteger('price_minor');
            $table->char('currency', 3)->default('INR');
            // Null means unlimited.
            $table->unsignedSmallInteger('max_branches')->nullable();
            $table->unsignedSmallInteger('max_employees')->nullable();
            $table->unsignedInteger('max_orders_per_month')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->foreignId('plan_id')->constrained()->restrictOnDelete();
            $table->enum('status', ['trialing', 'active', 'past_due', 'cancelled', 'expired']);
            // Copied from the plan, so later plan changes do not rewrite history.
            $table->unsignedInteger('price_minor');
            $table->char('currency', 3);
            $table->timestamp('starts_at');
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_ends_at')->index();
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedTinyInteger('live_marker')->nullable()
                ->virtualAs("if(status in ('trialing', 'active', 'past_due'), 1, null)");
            $table->timestamps();

            $table->unique(['shop_id', 'id']);
            $table->unique(['shop_id', 'live_marker']);
        });

        // A payment settles either a customer's order or a shop's subscription.
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('print_order_id')->nullable();
            $table->unsignedBigInteger('subscription_id')->nullable();
            $table->enum('method', ['cash', 'upi', 'online']);
            $table->enum('status', [
                'pending', 'paid', 'failed', 'cancelled', 'partially_refunded', 'refunded',
            ])->default('pending');
            $table->unsignedInteger('amount_minor');
            $table->unsignedInteger('refunded_minor')->default(0);
            $table->char('currency', 3);
            $table->string('gateway', 40)->nullable();
            $table->string('gateway_order_id', 100)->nullable();
            $table->string('gateway_payment_id', 100)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['shop_id', 'id']);
            $table->unique(['gateway', 'gateway_order_id']);
            $table->unique(['gateway', 'gateway_payment_id']);
            $table->index(['shop_id', 'status', 'paid_at']);
            $table->foreign(['shop_id', 'print_order_id'])->references(['shop_id', 'id'])->on('print_orders')->restrictOnDelete();
            $table->foreign(['shop_id', 'subscription_id'])->references(['shop_id', 'id'])->on('subscriptions')->restrictOnDelete();
        });

        DB::statement('alter table payments
            add constraint payments_one_purpose check ((print_order_id is null) <> (subscription_id is null)),
            add constraint payments_refund_within_amount check (refunded_minor <= amount_minor)');

        Schema::create('payment_refunds', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('shop_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('payment_id');
            $table->enum('status', ['pending', 'completed', 'failed'])->default('pending');
            $table->unsignedInteger('amount_minor');
            $table->string('reason')->nullable();
            $table->string('gateway_refund_id', 100)->nullable()->unique();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->foreign(['shop_id', 'payment_id'])->references(['shop_id', 'id'])->on('payments')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_refunds');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
    }
};
