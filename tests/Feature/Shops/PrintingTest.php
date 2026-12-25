<?php

namespace Tests\Feature\Shops;

use App\Enums\DeletionTrigger;
use App\Enums\PrintOrderStatus;
use App\Models\DeletionLog;
use App\Models\PrintFile;
use App\Models\PrintOrder;
use App\Models\PrivacySetting;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\PrintsDocuments;
use Tests\TestCase;

class PrintingTest extends TestCase
{
    use PrintsDocuments, RefreshDatabase;

    private string $customer;

    private string $url;

    private PrintFile $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openShop();
        $this->customer = $this->scan();
        $this->upload($this->customer, $this->pdf(3))->assertSessionHasNoErrors();
        $this->file = $this->latestFile();
        $this->url = "/orders/{$this->order()->public_id}";
    }

    private function send(): void
    {
        $this->post("{$this->customer}/order")->assertSessionHasNoErrors();
    }

    private function open(): string
    {
        return "{$this->url}/files/{$this->file->public_id}/open";
    }

    public function test_drafts_are_hidden_from_the_shop(): void
    {
        $this->actingAs($this->shop->owner);

        $this->get('/orders')->assertInertia(fn ($page) => $page->has('orders', 0));
        $this->get($this->url)->assertForbidden();
        $this->get($this->open())->assertForbidden();
        $this->post("{$this->url}/print")->assertForbidden();
    }

    public function test_the_shop_can_preview_and_print(): void
    {
        $this->send();
        $this->actingAs($this->shop->owner);

        $this->get('/orders')->assertInertia(fn ($page) => $page->has('orders', 1)->where('orders.0.status', 'pending'));
        $this->get($this->url)->assertOk()
            ->assertInertia(fn ($page) => $page->where('order.items.0.name', 'letter.pdf'))
            ->assertDontSee((string) $this->file->storage_key);

        $response = $this->get($this->get($this->open())->assertOk()->json('url'))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Content-Disposition', 'inline');
        $this->assertSame($this->pdfContents(3), $response->streamedContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'document.opened', 'actor_id' => $this->shop->owner_id, 'subject_public_id' => $this->file->public_id]);

        $this->post("{$this->url}/print")->assertSessionHasNoErrors();
        $this->assertSame(PrintOrderStatus::Printing, $this->order()->status);
    }

    public function test_outsiders_cannot_see_open_or_print_an_order(): void
    {
        $this->send();
        $link = $this->actingAs($this->shop->owner)->get($this->open())->json('url');

        // Someone with a shop of their own, and an account without one.
        foreach ([Shop::factory()->create()->owner, User::factory()->create()] as $outsider) {
            $this->flushSession();
            $this->actingAs($outsider);
            foreach ([$this->url, $this->open(), $link] as $address) {
                $this->get($address)->assertNotFound();
            }
            foreach (['print', 'printed', 'cancel'] as $step) {
                $this->post("{$this->url}/{$step}")->assertNotFound();
            }
        }

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get($link)->assertRedirect('/login');
        $this->get($this->url)->assertRedirect('/login');
        $this->assertTrue($this->latestFile()->isAccessible());
    }

    public function test_steps_cannot_be_skipped_but_printing_can_be_repeated(): void
    {
        $this->send();
        $deadline = $this->latestFile()->expires_at;
        $this->actingAs($this->shop->owner);

        $this->post("{$this->url}/printed")->assertSessionHasErrors('order');
        $this->post("{$this->url}/print")->assertSessionHasNoErrors();
        // Paper jams happen.
        $this->post("{$this->url}/print")->assertSessionHasNoErrors();
        $this->assertTrue($this->latestFile()->expires_at->equalTo($deadline));
        $this->post("{$this->url}/printed")->assertSessionHasNoErrors();
        foreach (['print', 'printed', 'cancel'] as $step) {
            $this->post("{$this->url}/{$step}")->assertSessionHasErrors('order');
        }
        $this->assertSame(PrintOrderStatus::Completed, $this->order()->status);
    }

    public function test_an_order_that_ran_out_of_time_cannot_be_printed(): void
    {
        $this->send();
        $this->actingAs($this->shop->owner)->post("{$this->url}/print");
        $this->travel(31)->minutes();

        // Before any job has run, and after.
        $this->post("{$this->url}/print")->assertSessionHasErrors('order');
        $this->artisan('proxex:erase-expired');
        $this->assertSame('deleted', $this->latestFile()->status->value);
        $this->assertSame(PrintOrderStatus::Expired, $this->order()->status);
        $this->post("{$this->url}/printed")->assertSessionHasErrors('order');
    }

    public function test_the_page_lists_exactly_the_ordered_pages(): void
    {
        $this->put("{$this->customer}/files/{$this->file->public_id}", $this->printOptions(['page_selection' => '1,3']));
        $this->send();
        $item = $this->platformWide(fn () => $this->order()->items()->sole());

        $this->actingAs($this->shop->owner)->get($this->url)->assertInertia(fn ($page) => $page->where("pages.{$item->public_id}", [1, 3]));
    }

    public function test_a_file_cannot_be_opened_through_a_different_order(): void
    {
        $this->send();
        $this->upload($this->customer);
        $this->send();

        // $this->url still names the first order.
        $this->actingAs($this->shop->owner)->get("{$this->url}/files/{$this->latestFile()->public_id}/open")->assertNotFound();
    }

    public function test_the_address_of_a_document_must_be_signed_and_expires(): void
    {
        $this->send();
        $this->actingAs($this->shop->owner);
        $link = $this->get($this->open())->json('url');

        $this->get(strtok($link, '?'))->assertForbidden();
        $this->travel(3)->minutes();
        $this->get($link)->assertForbidden();
    }

    public function test_confirming_starts_the_deletion_countdown(): void
    {
        $this->freezeSecond();
        $this->send();
        $deadline = $this->latestFile()->expires_at;
        $this->actingAs($this->shop->owner)->post("{$this->url}/print");
        // Starting changes nothing: only the operator's confirmation counts.
        $this->assertTrue($this->latestFile()->expires_at->equalTo($deadline));

        $this->post("{$this->url}/printed")->assertSessionHasNoErrors();

        $this->assertSame(PrintOrderStatus::Completed, $this->order()->status);
        $this->assertNotNull($this->order()->completed_at);
        $this->assertTrue($this->latestFile()->expires_at->equalTo(now()->addMinute()));

        $this->travel(59)->seconds();
        $link = $this->get($this->open())->assertOk()->json('url');
        $this->artisan('proxex:erase-expired');
        $this->assertTrue($this->latestFile()->isAccessible());

        $this->travel(2)->seconds();
        $this->get($link)->assertStatus(410);
        $this->artisan('proxex:erase-expired');
        $this->assertSame('deleted', $this->latestFile()->status->value);
        $log = $this->platformWide(fn () => DeletionLog::query()->sole());
        $this->assertSame([DeletionTrigger::RetentionAfterPrint, 'verified'], [$log->trigger, $log->status->value]);
        $this->assertSame(PrintOrderStatus::Completed, $this->order()->status);
    }

    public function test_two_minutes_is_used_when_the_policy_says_so(): void
    {
        PrivacySetting::current()->forceFill(['after_print_minutes' => 2])->save();
        $this->freezeSecond();
        $this->send();
        $this->actingAs($this->shop->owner)->post("{$this->url}/print");
        $this->post("{$this->url}/printed");

        $this->assertTrue($this->latestFile()->expires_at->equalTo(now()->addMinutes(2)));
    }

    public function test_printing_never_extends_a_deadline(): void
    {
        $this->send();
        $deadline = $this->latestFile()->expires_at;
        $this->travelTo($deadline->subSeconds(20));

        $this->actingAs($this->shop->owner)->post("{$this->url}/print")->assertSessionHasNoErrors();
        $this->assertTrue($this->latestFile()->expires_at->equalTo($deadline));
        $this->post("{$this->url}/printed");
        $this->assertTrue($this->latestFile()->expires_at->equalTo($deadline));
    }

    public function test_a_file_the_customer_deletes_during_printing_is_gone_for_the_shop(): void
    {
        $this->send();
        $link = $this->actingAs($this->shop->owner)->get($this->open())->json('url');
        $this->post("{$this->url}/print");
        $this->delete("{$this->customer}/files/{$this->file->public_id}");

        $this->get($link)->assertStatus(410);
        $this->get($this->open())->assertStatus(410);
        $this->get($this->url)->assertInertia(fn ($page) => $page->where('order.items.0.fileId', null)->where('order.status', 'deleted'));
    }

    public function test_the_shop_has_no_route_to_download_delete_or_extend(): void
    {
        $this->send();
        $this->actingAs($this->shop->owner);
        $address = "{$this->url}/files/{$this->file->public_id}";

        $this->delete($address)->assertNotFound();
        $this->put($address, ['expires_at' => now()->addYear()])->assertNotFound();
        $this->get("{$address}/download")->assertNotFound();
        $this->delete($this->url)->assertStatus(405);
        $this->assertTrue($this->latestFile()->isAccessible());
    }

    public function test_new_files_start_in_the_orientation_of_the_document(): void
    {
        $wide = UploadedFile::fake()->createWithContent('wide.pdf', str_replace('[0 0 595 842]', '[0 0 842 595]', $this->pdfContents()));
        $turned = UploadedFile::fake()->createWithContent('turned.pdf', str_replace('/MediaBox [0 0 595 842]', '/Rotate 90 /MediaBox [0 0 595 842]', $this->pdfContents()));

        foreach (['portrait' => $this->pdf(), 'landscape' => $wide] as $expected => $file) {
            $this->upload($this->customer, $file)->assertSessionHasNoErrors();
            $this->assertSame($expected, $this->platformWide(fn () => PrintOrder::query()->sole()->items()->latest('id')->first()->orientation->value));
        }
        $this->upload($this->customer, $turned)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('print_order_items', ['print_file_id' => $this->latestFile()->id, 'orientation' => 'landscape']);
    }
}
