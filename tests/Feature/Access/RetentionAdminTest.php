<?php

namespace Tests\Feature\Access;

use App\Enums\DeletionStatus;
use App\Enums\PrintFileStatus;
use App\Models\AuditLog;
use App\Models\DeletionLog;
use App\Models\PrintFile;
use App\Models\PrivacySetting;
use App\Models\Shop;
use App\Models\ShopEmployee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RetentionAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documents');
        $this->admin = User::factory()->masterAdmin()->create();
    }

    /** @return array{int, int} */
    private function policy(): array
    {
        $policy = PrivacySetting::current();

        return [$policy->after_print_minutes->value, $policy->unprinted_minutes->value];
    }

    public function test_the_master_admin_changes_retention_and_it_is_recorded(): void
    {
        $this->actingAs($this->admin)->put('/admin/privacy', ['after_print_minutes' => 2, 'unprinted_minutes' => 15])->assertSessionHasNoErrors();

        $this->assertSame([2, 15], $this->policy());
        $log = $this->platformWide(fn () => AuditLog::query()->where('action', 'privacy.retention_changed')->sole());
        $this->assertSame($this->admin->id, $log->actor_id);
        $this->assertEquals(['from' => ['after_print_minutes' => 1, 'unprinted_minutes' => 30], 'to' => ['after_print_minutes' => 2, 'unprinted_minutes' => 15]], $log->details);
        $this->get('/admin/privacy')->assertInertia(fn ($page) => $page->where('afterPrint', 2)->where('changed.by', $this->admin->name));

        // Saving the same values again is not a change.
        $this->put('/admin/privacy', ['after_print_minutes' => 2, 'unprinted_minutes' => 15]);
        $this->assertSame(1, $this->platformWide(fn () => AuditLog::query()->where('action', 'privacy.retention_changed')->count()));
    }

    #[TestWith([['after_print_minutes' => 3, 'unprinted_minutes' => 30]])]
    #[TestWith([['after_print_minutes' => 0, 'unprinted_minutes' => 30]])]
    #[TestWith([['after_print_minutes' => 1, 'unprinted_minutes' => 1440]])]
    #[TestWith([['after_print_minutes' => 'never', 'unprinted_minutes' => null]])]
    #[TestWith([['after_print_minutes' => [1], 'unprinted_minutes' => 30]])]
    #[TestWith([['unprinted_minutes' => 30]])]
    public function test_other_durations_are_refused(array $data): void
    {
        $this->actingAs($this->admin)->put('/admin/privacy', $data)->assertSessionHasErrors();

        $this->assertSame([1, 30], $this->policy());
    }

    public function test_the_fixed_rules_cannot_be_switched_by_a_request(): void
    {
        $this->actingAs($this->admin)->put('/admin/privacy', [
            'after_print_minutes' => 1, 'unprinted_minutes' => 30, 'shop_can_download' => true, 'customer_can_delete' => false,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('audit_logs', ['action' => 'privacy.retention_changed']);
    }

    public function test_nobody_else_reaches_retention_or_deletion_pages(): void
    {
        $shop = Shop::factory()->create();
        $employee = $this->platformWide(fn () => ShopEmployee::factory()->for($shop)->create());
        $file = $this->platformWide(fn () => PrintFile::factory()->for($shop)->create());

        $this->get('/admin/privacy')->assertRedirect('/login');

        foreach ([$shop->owner, $employee->user] as $user) {
            $this->flushSession();
            $this->actingAs($user);
            $this->get('/admin/privacy')->assertForbidden();
            $this->put('/admin/privacy', ['after_print_minutes' => 2, 'unprinted_minutes' => 60])->assertForbidden();
            $this->get('/admin/deletions')->assertForbidden();
            $this->post("/admin/deletions/{$file->public_id}/retry")->assertForbidden();
            $this->get('/dashboard');
        }

        $this->assertSame([1, 30], $this->policy());
    }

    public function test_the_deletions_page_shows_failures_and_no_private_details(): void
    {
        $file = $this->failedFile();

        $page = $this->actingAs($this->admin)->get('/admin/deletions')->assertInertia(fn ($page) => $page
            ->has('troubled', 1)->where('troubled.0.id', $file->public_id)->where('troubled.0.attempts', 3)
            ->where('deletionProblems', 1)->has('logs.data', 1)->where('health.isSweeping', false));

        $page->assertDontSee('document.pdf')->assertDontSee((string) $file->storage_key);
        $this->get('/admin/deletions?search=PX-NOTHING')->assertInertia(fn ($page) => $page->has('logs.data', 0));
    }

    public function test_the_master_admin_can_retry_a_failed_deletion(): void
    {
        $file = $this->failedFile();

        $this->actingAs($this->admin)->post("/admin/deletions/{$file->public_id}/retry")
            ->assertSessionHas('notice', 'The document is deleted and checked.');

        $this->assertSame(PrintFileStatus::Deleted, $this->platformWide(fn () => $file->fresh()?->status));
        $this->get('/admin/deletions')->assertInertia(fn ($page) => $page->has('troubled', 0)->where('day.verified', 1));
    }

    public function test_retrying_cannot_delete_a_file_early(): void
    {
        $file = $this->platformWide(fn () => PrintFile::factory()->create());

        $this->actingAs($this->admin)->post("/admin/deletions/{$file->public_id}/retry");

        $this->assertSame(PrintFileStatus::Stored, $this->platformWide(fn () => $file->fresh()?->status));
        $this->post('/admin/deletions/unknown/retry')->assertNotFound();
    }

    private function failedFile(): PrintFile
    {
        return $this->platformWide(function (): PrintFile {
            $file = PrintFile::factory()->create();
            $file->forceFill(['status' => PrintFileStatus::DeletionFailed, 'access_revoked_at' => now()])->save();
            DeletionLog::factory()->for($file->shop)->create([
                'file_public_id' => $file->public_id, 'status' => DeletionStatus::Failed, 'attempts' => 3, 'error_code' => 'still_present', 'last_attempt_at' => now(),
            ]);

            return $file;
        });
    }
}
