<?php

namespace Tests\Feature;

use App\Enums\EmployeePermission;
use App\Enums\UnprintedExpiry;
use App\Models\PrivacySetting;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PrivacyPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_policy_exists_right_after_migrating(): void
    {
        $policy = PrivacySetting::current();
        $now = CarbonImmutable::parse('2026-01-01 10:00:00');

        $this->assertSame('10:01', $policy->printedDeadline($now)->format('H:i'));
        $this->assertSame('10:30', $policy->unprintedDeadline($now)->format('H:i'));
    }

    #[TestWith(['after_print_minutes', 0])]
    #[TestWith(['after_print_minutes', 3])]
    #[TestWith(['unprinted_minutes', 0])]
    #[TestWith(['unprinted_minutes', 45])]
    #[TestWith(['unprinted_minutes', 120])]
    public function test_the_database_rejects_other_durations(string $column, int $minutes): void
    {
        $this->expectException(QueryException::class);

        DB::table('privacy_settings')->update([$column => $minutes]);
    }

    public function test_the_model_rejects_other_durations(): void
    {
        $this->expectException(\ValueError::class);

        PrivacySetting::current()->forceFill(['unprinted_minutes' => 45]);
    }

    public function test_an_allowed_duration_can_be_set(): void
    {
        PrivacySetting::current()->forceFill(['unprinted_minutes' => UnprintedExpiry::FifteenMinutes])->save();

        $this->assertSame(UnprintedExpiry::FifteenMinutes, PrivacySetting::current()->unprinted_minutes);
    }

    public function test_there_can_only_be_one_policy(): void
    {
        $this->expectException(QueryException::class);

        DB::table('privacy_settings')->insert(['id' => 2, 'after_print_minutes' => 1, 'unprinted_minutes' => 15]);
    }

    public function test_fixed_rules_are_not_stored_as_settings(): void
    {
        $this->assertTrue(PrivacySetting::CUSTOMER_CAN_DELETE);
        $this->assertFalse(PrivacySetting::SHOP_CAN_DOWNLOAD);
        $this->assertFalse(PrivacySetting::SHOP_CAN_DELETE);

        foreach (['privacy_settings', 'print_settings', 'shops'] as $table) {
            foreach (Schema::getColumnListing($table) as $column) {
                $this->assertDoesNotMatchRegularExpression('/download|can_delete|allow_delete/', $column);
            }
        }
    }

    public function test_no_employee_permission_covers_downloads_deletion_or_retention(): void
    {
        foreach (EmployeePermission::cases() as $permission) {
            $this->assertDoesNotMatchRegularExpression('/download|delete|retention|privacy|file|document/', $permission->value);
        }
    }
}
