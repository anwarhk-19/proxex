<?php

namespace Tests\Feature\Customer;

use App\Documents\DeletionMonitor;
use App\Documents\DocumentEraser;
use App\Documents\DocumentVault;
use App\Enums\DeletionTrigger;
use App\Enums\PrintFileStatus;
use App\Enums\UserStatus;
use App\Jobs\EraseDocument;
use App\Models\DeletionHealth;
use App\Models\DeletionLog;
use App\Models\PrintFile;
use App\Models\PrintOrderItem;
use App\Models\PrintSession;
use App\Models\PrivacySetting;
use App\Models\User;
use App\Notifications\DeletionProblem;
use App\Tenancy\ShopContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\PrintsDocuments;
use Tests\TestCase;

class DeletionEngineTest extends TestCase
{
    use PrintsDocuments, RefreshDatabase;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->openShop();
        $this->url = $this->scan();
    }

    private function sendOrder(): PrintFile
    {
        $this->upload($this->url);
        $this->post("{$this->url}/order", ['total' => 200])->assertSessionHasNoErrors();

        return $this->latestFile();
    }

    private function printOrder(): void
    {
        $address = "/shops/{$this->shop->public_id}/orders/{$this->order()->public_id}/print";
        $this->actingAs($this->shop->owner)->post($address)->assertSessionHasNoErrors();
        $this->post("{$address}/result", ['printed' => true])->assertSessionHasNoErrors();
    }

    private function log(PrintFile $file): DeletionLog
    {
        return $this->platformWide(fn () => DeletionLog::query()->where('file_public_id', $file->public_id)->firstOrFail());
    }

    private function breakTheDisk(): void
    {
        $this->partialMock(DocumentVault::class)->shouldReceive('destroy')->andThrow(new \RuntimeException('/srv/secret/path'));
    }

    #[TestWith([1])]
    #[TestWith([2])]
    public function test_a_printed_file_is_deleted_exactly_at_the_deadline(int $minutes): void
    {
        PrivacySetting::current()->forceFill(['after_print_minutes' => $minutes])->save();
        $file = $this->sendOrder();
        Queue::fake([EraseDocument::class]);

        $this->printOrder();

        $deadline = now()->addMinutes($minutes);
        Queue::assertPushedOn('deletions', EraseDocument::class, fn (EraseDocument $job) => $job->fileId === $file->id && $deadline->equalTo($job->delay));
        $job = new EraseDocument($file->id);

        $this->travel($minutes * 60 - 1)->seconds();
        app()->call([$job, 'handle']);
        $this->assertTrue($this->latestFile()->isAccessible());

        $this->travel(1)->seconds();
        app()->call([$job, 'handle']);
        $this->assertSame(PrintFileStatus::Deleted, $this->latestFile()->status);
        Storage::disk('documents')->assertMissing((string) $file->storage_key);
        $this->assertSame([DeletionTrigger::RetentionAfterPrint, 0], [$this->log($file)->trigger, (int) $this->log($file)->due_at->diffInSeconds($this->log($file)->verified_at)]);
    }

    #[TestWith([15])]
    #[TestWith([60])]
    public function test_an_upload_schedules_its_own_deletion(int $minutes): void
    {
        PrivacySetting::current()->forceFill(['unprinted_minutes' => $minutes])->save();
        Queue::fake([EraseDocument::class]);

        $this->upload($this->url);

        Queue::assertPushed(EraseDocument::class, fn (EraseDocument $job) => now()->addMinutes($minutes)->equalTo($job->delay));
    }

    public function test_the_scheduler_deletes_files_itself_when_no_worker_runs(): void
    {
        $file = $this->sendOrder();
        // Accepts jobs and never runs them.
        config(['queue.default' => 'null']);

        // The queue gets its chance first.
        $this->travelTo($file->expires_at->addMinute());
        $this->artisan('proxex:erase-expired');
        $this->assertSame(PrintFileStatus::Stored, $this->latestFile()->status);

        $this->travel(2)->minutes();
        $this->artisan('proxex:erase-expired')->assertSuccessful();
        $this->assertSame(PrintFileStatus::Deleted, $this->latestFile()->status);
        $this->assertNotNull(DeletionHealth::current()->queue_stalled_at);
        $this->get('/up/deletions')->assertStatus(503);
    }

    public function test_a_broken_queue_stops_neither_uploads_nor_deletions(): void
    {
        config(['queue.default' => 'redis', 'database.redis.default.port' => 1, 'broadcasting.default' => 'reverb']);
        app('redis')->purge('default');

        $file = $this->sendOrder();
        $this->travelTo($file->expires_at->addMinutes(3));
        $this->artisan('proxex:erase-expired')->assertSuccessful();

        $this->assertSame(PrintFileStatus::Deleted, $this->latestFile()->status);
        Storage::disk('documents')->assertDirectoryEmpty('/');
    }

    public function test_a_slower_attempt_cannot_undo_a_verified_deletion(): void
    {
        $file = $this->sendOrder();
        $real = new DocumentVault;
        // While this attempt works on the disk, another one finishes, and then this one fails.
        $this->partialMock(DocumentVault::class)->shouldReceive('destroy')->once()->andReturnUsing(function () use ($file, $real): never {
            $this->app->instance(DocumentVault::class, $real);
            app(DocumentEraser::class)->erase($file, DeletionTrigger::UnprintedExpiry);

            throw new \RuntimeException;
        });

        $done = app(ShopContext::class)->runFor($this->shop, fn () => app(DocumentEraser::class)->erase($file, DeletionTrigger::CustomerRequest));

        $this->assertTrue($done);
        $this->assertSame(PrintFileStatus::Deleted, $this->latestFile()->status);
        $this->assertSame('verified', $this->log($file)->status->value);
    }

    public function test_repeated_failures_alert_every_active_master_admin_once_an_hour(): void
    {
        Notification::fake();
        [$admin, $disabled] = [User::factory()->masterAdmin()->create(), User::factory()->masterAdmin()->create(['status' => UserStatus::Suspended])];
        $file = $this->sendOrder();
        $this->travelTo($file->expires_at);
        $this->breakTheDisk();

        $attempt = fn () => app()->call([new EraseDocument($file->id), 'handle']);

        $attempt();
        $attempt();
        app(DeletionMonitor::class)->alert();
        Notification::assertNothingSent();

        $attempt();
        app(DeletionMonitor::class)->alert();
        app(DeletionMonitor::class)->alert();
        Notification::assertSentToTimes($admin, DeletionProblem::class, 1);
        Notification::assertNotSentTo([$disabled, $this->shop->owner], DeletionProblem::class);
        $this->assertNotNull($this->log($file)->alerted_at);
        // The address of the file on the disk stays out of the record and the email.
        $this->assertSame('RuntimeException', $this->log($file)->error_code);

        $this->travel(61)->minutes();
        $this->artisan('proxex:erase-expired');
        Notification::assertSentToTimes($admin, DeletionProblem::class, 2);

        $this->app->instance(DocumentVault::class, new DocumentVault);
        $this->artisan('proxex:erase-expired');
        $this->assertSame(PrintFileStatus::Deleted, $this->latestFile()->status);
        $this->assertNull(DeletionHealth::current()->alerted_at);
        $this->get('/up/deletions')->assertOk();
    }

    public function test_the_health_address_fails_when_the_scheduler_stops(): void
    {
        $this->get('/up/deletions')->assertStatus(503);
        $this->artisan('proxex:erase-expired');
        $this->get('/up/deletions')->assertOk()->assertSee('ok');

        $this->travel(6)->minutes();
        $this->get('/up/deletions')->assertStatus(503)->assertSee('failing');
    }

    public function test_leftovers_on_the_disk_are_found_and_removed(): void
    {
        $file = $this->sendOrder();
        $leftover = Str::random(40);
        $disk = Storage::disk('documents');
        $disk->put("{$leftover}/document", 'x');
        $disk->put('lost+found/other', 'x');

        $this->artisan('proxex:verify-deletions')->assertSuccessful();

        $disk->assertMissing($leftover);
        // Files in use, and things this application did not write, are left alone.
        $disk->assertExists(["{$file->storage_key}/document", 'lost+found/other']);
        $this->assertSame(1, DeletionHealth::current()->leftovers_removed);
        $this->assertDatabaseHas('audit_logs', ['action' => 'deletion.leftovers_removed']);
    }

    public function test_metadata_goes_after_a_day_and_the_order_stays(): void
    {
        $file = $this->sendOrder();
        $order = $this->order();
        $this->delete("{$this->url}/files/{$file->public_id}");
        $this->travel(23)->hours();
        $this->artisan('proxex:prune-metadata')->assertSuccessful();
        $this->assertDatabaseCount('print_files', 1);

        $this->travel(26)->hours();
        $this->artisan('proxex:prune-metadata')->assertSuccessful();

        $this->assertDatabaseCount('print_files', 0);
        $this->assertDatabaseCount('print_sessions', 0);
        $this->assertDatabaseHas('print_orders', ['id' => $order->id, 'print_session_id' => null, 'session_reference' => $order->session_reference]);
        $this->assertNull($this->platformWide(fn () => PrintOrderItem::query()->sole()->print_file_id));
        $this->assertSame('verified', $this->log($file)->status->value);
        $this->actingAs($this->shop->owner)->get("/shops/{$this->shop->public_id}/orders/{$order->public_id}")
            ->assertInertia(fn ($page) => $page->where('order.items.0.isErased', true));
    }

    public function test_a_session_that_still_has_a_file_is_kept(): void
    {
        $this->sendOrder();
        $this->breakTheDisk();
        $this->travel(3)->days();
        $this->artisan('proxex:erase-expired');
        $this->artisan('proxex:prune-metadata')->assertSuccessful();

        $this->assertSame(1, $this->platformWide(fn () => PrintSession::query()->count()));
        $this->assertDatabaseCount('print_files', 1);
    }
}
