<?php

namespace Tests\Feature\Database;

use App\Enums\PaymentStatus;
use App\Enums\PrintFileStatus;
use App\Enums\QrCodeStatus;
use App\Enums\SubscriptionStatus;
use App\Models\DeletionLog;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\PrintFile;
use App\Models\PrintJob;
use App\Models\PrintOrder;
use App\Models\PrintSession;
use App\Models\QrCode;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Models\Subscription;
use App\Models\User;
use App\Tenancy\ShopContext;
use BackedEnum;
use Closure;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaRulesTest extends TestCase
{
    use RefreshDatabase;

    private function assertRejected(Closure $write, string $rule): void
    {
        try {
            $this->platformWide($write);
        } catch (QueryException $e) {
            $this->assertStringContainsString($rule, $e->getMessage());

            return;
        }

        $this->fail("The database accepted a row that breaks [{$rule}].");
    }

    public function test_all_required_tables_exist(): void
    {
        foreach ([
            'users', 'shops', 'shop_branches', 'shop_employees', 'printers', 'qr_codes',
            'print_sessions', 'print_orders', 'print_files', 'print_settings', 'print_jobs',
            'payments', 'subscriptions', 'privacy_settings', 'deletion_logs', 'audit_logs', 'notifications',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Table {$table} is missing.");
        }
    }

    public function test_database_enums_match_the_application_enums(): void
    {
        $checked = 0;

        foreach (glob(app_path('Models/*.php')) ?: [] as $path) {
            /** @var class-string<Model> $class */
            $class = 'App\\Models\\'.basename($path, '.php');
            $model = new $class;
            $types = array_column(Schema::getColumns($model->getTable()), 'type', 'name');

            foreach ($model->getCasts() as $column => $cast) {
                if (! is_a($cast, BackedEnum::class, true) || ! str_starts_with($types[$column], 'enum(')) {
                    continue;
                }

                preg_match_all("/'([^']+)'/", $types[$column], $values);
                $this->assertSame(array_column($cast::cases(), 'value'), $values[1], "{$class}::{$column}");
                $checked++;
            }
        }

        $this->assertGreaterThanOrEqual(20, $checked);
    }

    public function test_permanent_records_have_no_column_for_file_names_or_paths(): void
    {
        foreach (['print_orders', 'print_order_items', 'print_jobs', 'deletion_logs', 'payments'] as $table) {
            foreach (Schema::getColumnListing($table) as $column) {
                $this->assertDoesNotMatchRegularExpression('/file_?name|original|path|storage|token|customer/', $column, $table);
            }
        }
    }

    public function test_a_file_cannot_exist_without_a_deadline(): void
    {
        $this->assertRejected(fn () => PrintFile::factory()->create(['expires_at' => null]), 'expires_at');
    }

    public function test_a_file_cannot_be_marked_deleted_while_private_details_remain(): void
    {
        $file = $this->platformWide(fn () => PrintFile::factory()->create());
        $deleted = ['status' => PrintFileStatus::Deleted, 'access_revoked_at' => now(), 'purged_at' => now()];
        $scrubbed = ['original_name' => null, 'storage_key' => null, 'encryption_key' => null];

        foreach (array_keys($scrubbed) as $left) {
            $partial = array_diff_key($scrubbed, [$left => true]);
            $this->assertRejected(
                fn () => $file->fresh()?->forceFill([...$deleted, ...$partial])->save(),
                'print_files_deleted_is_scrubbed',
            );
        }

        $this->platformWide(fn () => $file->fresh()?->forceFill([...$deleted, ...$scrubbed])->save());
        $this->assertDatabaseHas('print_files', ['id' => $file->id, 'status' => 'deleted', 'original_name' => null]);
    }

    public function test_deletion_cannot_start_before_access_is_revoked(): void
    {
        $this->assertRejected(
            fn () => PrintFile::factory()->create(['status' => PrintFileStatus::Deleting]),
            'print_files_deleting_is_revoked',
        );
    }

    public function test_file_names_and_keys_are_encrypted_at_rest(): void
    {
        $file = $this->platformWide(fn () => PrintFile::factory()->create(['original_name' => 'medical-report.pdf']));
        $row = (array) DB::table('print_files')->find($file->id);

        $this->assertStringNotContainsString('medical-report', $row['original_name']);
        $this->assertNotSame($file->encryption_key, $row['encryption_key']);
        $this->assertSame('medical-report.pdf', $this->platformWide(fn () => $file->fresh()?->original_name));
    }

    public function test_file_access_ends_at_the_deadline_without_waiting_for_a_job(): void
    {
        $file = $this->platformWide(fn () => PrintFile::factory()->create(['expires_at' => now()->addMinute()]));
        $this->assertTrue($file->isAccessible());

        $this->travel(61)->seconds();
        $this->assertFalse($file->isAccessible());
    }

    public function test_tokens_are_compared_case_sensitively(): void
    {
        $code = $this->platformWide(fn () => QrCode::factory()->create(['token' => 'AbCdEf']));

        $this->assertTrue(DB::table('qr_codes')->where('token', $code->token)->exists());
        $this->assertFalse(DB::table('qr_codes')->where('token', 'abcdef')->exists());
    }

    public function test_a_shop_has_one_active_qr_code_but_keeps_revoked_ones(): void
    {
        $shop = Shop::factory()->create();
        $this->platformWide(function () use ($shop) {
            QrCode::factory()->for($shop)->revoked()->count(2)->create();
            QrCode::factory()->for($shop)->create();
        });

        $this->assertRejected(fn () => QrCode::factory()->for($shop)->create(['status' => QrCodeStatus::Active]), 'active_slot');
    }

    public function test_a_shop_has_one_primary_branch_and_one_live_subscription(): void
    {
        $shop = Shop::factory()->create();
        $this->platformWide(function () use ($shop) {
            ShopBranch::factory()->for($shop)->create(['is_primary' => true]);
            Subscription::factory()->for($shop)->create(['status' => SubscriptionStatus::Expired]);
            Subscription::factory()->for($shop)->create();
        });

        $this->assertRejected(fn () => ShopBranch::factory()->for($shop)->create(['is_primary' => true]), 'primary_marker');
        $this->assertRejected(fn () => Subscription::factory()->for($shop)->create(), 'live_marker');
    }

    public function test_payments_have_one_purpose_and_refunds_stay_within_the_amount(): void
    {
        $this->assertRejected(fn () => Payment::factory()->create(['print_order_id' => null]), 'payments_one_purpose');
        $this->assertRejected(
            fn () => Payment::factory()->create(['amount_minor' => 100, 'refunded_minor' => 101, 'status' => PaymentStatus::Refunded]),
            'payments_refund_within_amount',
        );
    }

    public function test_a_deletion_is_only_verified_with_a_verification_time(): void
    {
        $this->assertRejected(fn () => DeletionLog::factory()->create(['status' => 'verified']), 'deletion_logs_verified_has_time');
    }

    public function test_internal_ids_and_secrets_are_not_serialized(): void
    {
        [$file, $session, $user] = $this->platformWide(fn () => [
            PrintFile::factory()->create(), PrintSession::factory()->create(), User::factory()->create(),
        ]);

        $this->assertEmpty(array_intersect(['id', 'storage_key', 'encryption_key'], array_keys($file->toArray())));
        $this->assertEmpty(array_intersect(['id', 'token_hash'], array_keys($session->toArray())));
        $this->assertEmpty(array_intersect(['id', 'password', 'remember_token'], array_keys($user->toArray())));
    }

    public function test_the_remaining_factories_produce_valid_rows(): void
    {
        $this->platformWide(function () {
            $this->assertModelExists(PrintJob::factory()->create());
            $this->assertModelExists(PaymentRefund::factory()->create());
            $this->assertMatchesRegularExpression('/^PX-[2-9A-Z]{8}$/', PrintOrder::factory()->create()->reference);
        });
    }

    public function test_demo_data_seeds_here_but_not_in_production(): void
    {
        $this->seed();
        $this->assertDatabaseCount('print_prices', 12);

        app()->detectEnvironment(fn () => 'production');
        $this->expectException(\RuntimeException::class);
        app(DatabaseSeeder::class)->run(app(ShopContext::class));
    }
}
