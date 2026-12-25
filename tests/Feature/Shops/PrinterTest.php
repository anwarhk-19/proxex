<?php

namespace Tests\Feature\Shops;

use App\Enums\EmployeePermission;
use App\Models\Printer;
use App\Models\PrintJob;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Models\ShopEmployee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PrintsDocuments;
use Tests\TestCase;

class PrinterTest extends TestCase
{
    use PrintsDocuments, RefreshDatabase;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openShop();
        $this->url = "/shops/{$this->shop->public_id}";
    }

    /** @return array<string, mixed> */
    private function form(array $changes = []): array
    {
        return [
            'name' => 'Laser', 'model' => null, 'location' => null, 'branch' => null, 'supports_color' => false, 'supports_duplex' => true,
            'paper_sizes' => ['a4', 'a3'], 'is_default' => true, 'is_active' => true, ...$changes,
        ];
    }

    public function test_an_owner_adds_edits_and_removes_printers(): void
    {
        $this->actingAs($this->shop->owner)->post("{$this->url}/printers", $this->form())->assertRedirect()->assertSessionHasNoErrors();
        $this->post("{$this->url}/printers", $this->form(['name' => 'Inkjet']))->assertRedirect()->assertSessionHasNoErrors();

        // Only the latest default stays the default.
        [$laser, $inkjet] = $this->platformWide(fn () => Printer::query()->orderBy('id')->get()->all());
        $this->assertSame([false, true], [$laser->is_default, $inkjet->is_default]);

        $this->put("{$this->url}/printers/{$inkjet->public_id}", $this->form(['name' => 'Ink', 'is_active' => false]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('printers', ['id' => $inkjet->id, 'name' => 'Ink', 'is_active' => false, 'is_default' => false]);

        $this->delete("{$this->url}/printers/{$laser->public_id}")->assertRedirect()->assertSessionHasNoErrors();
        $this->get("{$this->url}/printers")->assertInertia(fn ($page) => $page->has('printers', 1)->where('printers.0.name', 'Ink'));
    }

    public function test_bad_printers_are_refused(): void
    {
        $foreign = $this->platformWide(fn () => ShopBranch::factory()->create());
        $this->actingAs($this->shop->owner);

        $this->post("{$this->url}/printers", $this->form(['paper_sizes' => []]))->assertSessionHasErrors('paper_sizes');
        $this->post("{$this->url}/printers", $this->form(['paper_sizes' => ['a9']]))->assertSessionHasErrors('paper_sizes.0');
        $this->post("{$this->url}/printers", $this->form(['branch' => $foreign->public_id]))->assertSessionHasErrors('branch');
        $this->assertDatabaseCount('printers', 0);
    }

    public function test_managing_printers_needs_the_permission_and_the_right_shop(): void
    {
        $plain = $this->platformWide(fn () => ShopEmployee::factory()->for($this->shop)->create());
        $allowed = $this->platformWide(fn () => ShopEmployee::factory()->for($this->shop)->allowedTo(EmployeePermission::ManagePrinters)->create());
        $foreign = $this->platformWide(fn () => Printer::factory()->create());

        $this->actingAs($plain->user)->get("{$this->url}/printers")->assertForbidden();
        $this->post("{$this->url}/printers", $this->form())->assertForbidden();

        $this->flushSession();
        $this->actingAs($allowed->user)->post("{$this->url}/printers", $this->form())->assertRedirect()->assertSessionHasNoErrors();
        $this->put("{$this->url}/printers/{$foreign->public_id}", $this->form())->assertNotFound();
        $this->delete("{$this->url}/printers/{$foreign->public_id}")->assertNotFound();
    }

    public function test_the_chosen_printer_is_recorded(): void
    {
        $customer = $this->scan();
        $this->upload($customer);
        $this->post("{$customer}/order", ['total' => 200]);
        [$ours, $retired, $foreign] = $this->platformWide(fn () => [
            Printer::factory()->for($this->shop)->create(),
            Printer::factory()->for($this->shop)->create(['is_active' => false]),
            Printer::factory()->for(Shop::factory())->create(),
        ]);
        $address = "{$this->url}/orders/{$this->order()->public_id}";
        $this->actingAs($this->shop->owner)->get($address)->assertInertia(fn ($page) => $page->has('printers', 1));

        foreach ([$retired, $foreign] as $wrong) {
            $this->post("{$address}/print", ['printer' => $wrong->public_id])->assertSessionHasErrors('order');
        }
        $this->post("{$address}/print", ['printer' => $ours->public_id])->assertSessionHasNoErrors();
        $this->assertSame($ours->id, $this->platformWide(fn () => PrintJob::query()->sole()->printer_id));

        // Its name stays on the job after the printer is removed.
        $this->delete("{$this->url}/printers/{$ours->public_id}");
        $this->get($address)->assertInertia(fn ($page) => $page->where('job.printer', 'Front desk'));
    }
}
