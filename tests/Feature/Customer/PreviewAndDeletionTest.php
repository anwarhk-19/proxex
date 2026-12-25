<?php

namespace Tests\Feature\Customer;

use App\Documents\DocumentEraser;
use App\Documents\DocumentVault;
use App\Enums\DeletionTrigger;
use App\Enums\PrintOrderStatus;
use App\Jobs\EraseDocument;
use App\Models\DeletionLog;
use App\Models\PrintFile;
use App\Tenancy\ShopContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PrintsDocuments;
use Tests\TestCase;

class PreviewAndDeletionTest extends TestCase
{
    use PrintsDocuments, RefreshDatabase;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openShop();
        $this->url = $this->scan();
        $this->upload($this->url)->assertSessionHasNoErrors();
    }

    private function address(PrintFile $file): string
    {
        return "{$this->url}/files/{$file->public_id}";
    }

    private function log(PrintFile $file): DeletionLog
    {
        return $this->platformWide(fn () => DeletionLog::query()->where('file_public_id', $file->public_id)->sole());
    }

    private function assertErased(PrintFile $file): void
    {
        $this->assertDatabaseHas('print_files', [
            'id' => $file->id, 'status' => 'deleted', 'original_name' => null, 'storage_key' => null, 'encryption_key' => null,
        ]);
        Storage::disk('documents')->assertMissing("{$file->storage_key}/document");
        $this->assertFalse(Storage::disk('documents')->directoryExists((string) $file->storage_key));
        $this->assertSame('verified', $this->log($file)->status->value);
    }

    public function test_a_preview_needs_a_fresh_signed_address_and_the_session(): void
    {
        $file = $this->latestFile();
        $link = $this->getJson($this->address($file).'/preview')->assertOk()->json('url');

        $response = $this->get($link)->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Content-Disposition', 'inline')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('sandbox', (string) $response->headers->get('Content-Security-Policy'));
        $this->assertSame($this->pdfContents(), $response->streamedContent());
        $this->assertStringNotContainsString((string) $file->storage_key, $link);

        $this->get($this->address($file).'/content')->assertForbidden();
        $this->get($link.'0')->assertForbidden();

        $cookies = $this->defaultCookies;
        $this->forgetCookies();
        $this->get($link)->assertStatus(410);

        $this->defaultCookies = $cookies;
        $this->travel(3)->minutes();
        $this->get($link)->assertForbidden();
    }

    public function test_previews_stop_at_the_deadline_even_if_no_job_has_run(): void
    {
        $file = $this->latestFile();
        $this->travel(29)->minutes();
        $link = $this->getJson($this->address($file).'/preview')->assertOk()->json('url');

        $this->travel(61)->seconds();

        $this->get($link)->assertStatus(410);
        $this->getJson($this->address($file).'/preview')->assertStatus(410);
        $this->get($this->url)->assertInertia(fn ($page) => $page->where('draft.items.0.name', null)->where('draft.items.0.fileId', null));
    }

    public function test_deleting_a_file_is_immediate_and_kills_its_preview_address(): void
    {
        $file = $this->latestFile();
        $link = $this->getJson($this->address($file).'/preview')->json('url');

        $this->delete($this->address($file))->assertSessionHas('notice', 'File deleted.');

        $this->assertErased($file);
        $this->get($link)->assertStatus(410);
        $this->assertSame('customer_request', $this->log($file)->trigger->value);
        $this->assertSame(1, $this->log($file)->objects_deleted);
        $this->assertDatabaseCount('print_orders', 0);
    }

    public function test_deleting_twice_is_harmless(): void
    {
        $file = $this->latestFile();
        $this->delete($this->address($file));
        $this->delete($this->address($file))->assertRedirect();

        $this->assertSame(1, $this->log($file)->attempts);
    }

    public function test_derived_files_go_with_the_document(): void
    {
        $file = $this->latestFile();
        Storage::disk('documents')->put("{$file->storage_key}/pages/1.png", 'x');

        $this->delete($this->address($file));

        $this->assertErased($file);
        $this->assertSame(2, $this->log($file)->objects_deleted);
    }

    public function test_deleting_one_file_of_a_sent_order_lowers_the_price(): void
    {
        $this->upload($this->url, $this->pdf(4));
        $this->post("{$this->url}/order", ['total' => 1000])->assertSessionHasNoErrors();

        $this->delete($this->address($this->latestFile()));
        $this->assertSame([PrintOrderStatus::Pending, 200], [$this->order()->status, $this->order()->total_minor]);

        $first = $this->platformWide(fn () => PrintFile::query()->oldest('id')->firstOrFail());
        $this->delete($this->address($first));
        $this->assertSame(PrintOrderStatus::Deleted, $this->order()->status);
    }

    public function test_a_file_can_be_deleted_during_printing_with_an_honest_message(): void
    {
        $this->post("{$this->url}/order", ['total' => 200]);
        $this->platformWide(fn () => $this->order()->forceFill(['status' => PrintOrderStatus::Printing])->save());
        $file = $this->latestFile();

        $this->delete($this->address($file))
            ->assertSessionHas('notice', 'File deleted. Printing had already started, so ask the shop for any paper copies.');

        $this->assertErased($file);
        $this->assertSame(PrintOrderStatus::Printing, $this->order()->status);
    }

    public function test_the_sweep_deletes_unprinted_files_on_time_and_not_before(): void
    {
        $this->post("{$this->url}/order", ['total' => 200]);
        $file = $this->latestFile();

        $this->travel(29)->minutes();
        $this->artisan('proxex:erase-expired')->assertSuccessful();
        $this->assertTrue($this->latestFile()->isAccessible());

        $this->travel(61)->seconds();
        $this->artisan('proxex:erase-expired');
        $this->assertErased($file);
        $this->assertSame('unprinted_expiry', $this->log($file)->trigger->value);
        $this->assertSame(PrintOrderStatus::Expired, $this->order()->status);
    }

    public function test_a_queued_job_cannot_delete_a_file_that_is_not_due(): void
    {
        EraseDocument::dispatchSync($this->latestFile()->id);

        $this->assertTrue($this->latestFile()->isAccessible());
    }

    public function test_a_failed_deletion_revokes_access_and_is_retried(): void
    {
        $file = $this->latestFile();
        $real = new DocumentVault;
        $vault = $this->partialMock(DocumentVault::class);
        $vault->shouldReceive('destroy')->once()->andThrow(new \RuntimeException("cannot delete /srv/{$file->storage_key}"));

        Queue::fake([EraseDocument::class]);
        $this->delete($this->address($file))->assertRedirect();
        // Tried again within seconds, without waiting for the sweep.
        Queue::assertPushed(EraseDocument::class, 1);
        Queue::swap(Queue::getFacadeRoot()->queue);

        $this->assertStringContainsString('will be retried', session('notice'));
        $this->assertSame(['failed', 'RuntimeException'], [$this->log($file)->status->value, $this->log($file)->error_code]);
        $this->getJson($this->address($file).'/preview')->assertStatus(410);
        Storage::disk('documents')->assertExists("{$file->storage_key}/document");

        $this->app->instance(DocumentVault::class, $real);
        $this->artisan('proxex:erase-expired');

        $this->assertErased($file);
        // The reason it was first deleted is kept.
        $this->assertSame(['customer_request', 2], [$this->log($file)->trigger->value, $this->log($file)->attempts]);
    }

    public function test_a_deletion_that_leaves_something_behind_is_not_called_done(): void
    {
        $file = $this->latestFile();
        $this->partialMock(DocumentVault::class)->shouldReceive('destroy')->andReturn(1);

        $done = app(ShopContext::class)->runFor($this->shop, fn () => app(DocumentEraser::class)->erase($file, $this->trigger()));

        $this->assertFalse($done);
        $this->assertSame(['failed', 'still_present'], [$this->log($file)->status->value, $this->log($file)->error_code]);
    }

    private function trigger(): DeletionTrigger
    {
        return DeletionTrigger::CustomerRequest;
    }

    public function test_staff_have_no_way_into_customer_routes(): void
    {
        $file = $this->latestFile();
        $this->forgetCookies();

        $this->actingAs($this->shop->owner)->getJson($this->address($file).'/preview')->assertStatus(410);
        $this->delete($this->address($file))->assertStatus(410);
        $this->assertTrue($this->latestFile()->isAccessible());
    }
}
