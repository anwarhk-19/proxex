<?php

namespace Tests\Feature\Shops;

use App\Enums\EmployeePermission;
use App\Enums\QrCodeStatus;
use App\Models\PrintPrice;
use App\Models\PrintSetting;
use App\Models\QrCode;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Models\ShopEmployee;
use App\Support\QrImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QrCodeTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private QrCode $code;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shop = Shop::factory()->create(['name' => 'Corner Prints', 'slug' => 'corner-prints', 'tax_number' => 'TAX-SECRET']);
        $this->code = $this->platformWide(function () {
            PrintSetting::factory()->for($this->shop)->create();
            PrintPrice::factory()->for($this->shop)->create();

            return QrCode::factory()->for($this->shop)->create();
        });
        $this->url = "/shops/{$this->shop->public_id}/qr-codes";
    }

    public function test_scanning_opens_the_right_shop_and_counts_the_visit(): void
    {
        $response = $this->get("/p/{$this->code->token}")->assertRedirect()->assertHeader('X-Robots-Tag', 'noindex');

        $response->assertDontSee('TAX-SECRET')->assertDontSee($this->shop->owner->email)->assertDontSee($this->shop->public_id);
        $this->assertDatabaseHas('qr_codes', ['id' => $this->code->id, 'scan_count' => 1]);
        $this->assertDatabaseHas('print_sessions', ['shop_id' => $this->shop->id, 'qr_code_id' => $this->code->id]);
    }

    public function test_unknown_revoked_and_wrong_case_tokens_are_not_found(): void
    {
        $this->get('/p/'.str_repeat('A', 22))->assertNotFound();
        $this->get('/p/short')->assertNotFound();

        $swapped = strtr($this->code->token, array_combine([...range('a', 'z'), ...range('A', 'Z')], [...range('A', 'Z'), ...range('a', 'z')]));
        $this->get("/p/{$swapped}")->assertNotFound();

        $this->platformWide(fn () => $this->code->forceFill(['status' => QrCodeStatus::Revoked])->save());
        $this->get("/p/{$this->code->token}")->assertNotFound();
    }

    public function test_a_shop_that_cannot_take_orders_shows_as_closed(): void
    {
        $isOpen = fn (string $token): bool => $this->get("/p/{$token}")->isRedirect();
        [$branch, $branchCode] = $this->platformWide(function () {
            $branch = ShopBranch::factory()->for($this->shop)->create();

            return [$branch, QrCode::factory()->for($this->shop)->create(['branch_id' => $branch->id])];
        });
        $this->assertTrue($isOpen($branchCode->token));

        $this->platformWide(fn () => $branch->update(['is_active' => false]));
        $this->assertFalse($isOpen($branchCode->token));
        $this->assertTrue($isOpen($this->code->token));

        $this->platformWide(fn () => PrintSetting::query()->update(['accepts_orders' => false]));
        $this->assertFalse($isOpen($this->code->token));
        $this->platformWide(fn () => PrintSetting::query()->update(['accepts_orders' => true]));

        foreach (['pending', 'suspended'] as $status) {
            $this->shop->forceFill(['status' => $status])->save();
            $this->assertFalse($isOpen($this->code->token));
        }
    }

    public function test_scans_are_rate_limited(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->get('/p/'.str_repeat('A', 22));
        }

        $this->get("/p/{$this->code->token}")->assertStatus(429);
    }

    public function test_replacing_a_code_stops_the_old_one_at_once(): void
    {
        $this->actingAs($this->shop->owner)->post($this->url)->assertSessionHasNoErrors();

        $new = $this->platformWide(fn () => QrCode::query()->where('shop_id', $this->shop->id)->where('status', 'active')->sole());
        $this->assertNotSame($this->code->token, $new->token);
        $this->get("/p/{$this->code->token}")->assertNotFound();
        $this->get("/p/{$new->token}")->assertRedirect();
        $this->assertDatabaseHas('qr_codes', ['id' => $this->code->id, 'revoked_by' => $this->shop->owner_id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'qr_code.revoked', 'subject_public_id' => $this->code->public_id]);
    }

    public function test_a_branch_code_does_not_replace_the_shops_code(): void
    {
        $branch = $this->platformWide(fn () => ShopBranch::factory()->for($this->shop)->create());

        $this->actingAs($this->shop->owner)->post($this->url, ['branch' => $branch->public_id])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('qr_codes', ['branch_id' => $branch->id, 'status' => 'active']);
        $this->assertDatabaseHas('qr_codes', ['id' => $this->code->id, 'status' => 'active']);
    }

    public function test_a_code_can_be_turned_off(): void
    {
        $this->actingAs($this->shop->owner)->delete("{$this->url}/{$this->code->public_id}")->assertSessionHasNoErrors();

        $this->get("/p/{$this->code->token}")->assertNotFound();
        $this->get("{$this->url}/{$this->code->public_id}/poster")->assertNotFound();
        $this->delete("{$this->url}/{$this->code->public_id}")->assertNotFound();
        $this->get($this->url)->assertOk()->assertInertia(fn ($page) => $page->where('places.0.code', null));
    }

    public function test_codes_can_be_downloaded_and_printed(): void
    {
        $this->actingAs($this->shop->owner);
        $file = "{$this->url}/{$this->code->public_id}";

        $png = $this->get("{$file}/download/png")->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Disposition', 'attachment; filename="corner-prints-qr-code.png"');
        $this->assertSame([1200, 1200], array_slice((array) getimagesizefromstring((string) $png->getContent()), 0, 2));
        $this->get("{$file}/download/svg")->assertOk()->assertSee('<svg', false);
        $this->get("{$file}/download/pdf")->assertNotFound();
        $this->get("{$file}/poster")->assertOk()->assertInertia(fn ($page) => $page->component('Shop/QrPoster')->where('card.name', 'Corner Prints'));
        $this->assertSame(url("/p/{$this->code->token}"), app(QrImage::class)->url($this->code));
    }

    public function test_employees_need_the_permission(): void
    {
        $employee = $this->platformWide(fn () => ShopEmployee::factory()->for($this->shop)->create());
        $this->actingAs($employee->user);
        $file = "{$this->url}/{$this->code->public_id}";

        $this->get($this->url)->assertForbidden();
        $this->post($this->url)->assertForbidden();
        $this->delete($file)->assertForbidden();
        $this->get("{$file}/poster")->assertForbidden();
        $this->get("{$file}/download/png")->assertForbidden();

        $this->platformWide(fn () => $employee->forceFill(['permissions' => [EmployeePermission::ManageQrCodes]])->save());
        $this->get($this->url)->assertOk();
    }

    public function test_another_shops_code_or_branch_cannot_be_used(): void
    {
        [$foreignCode, $foreignBranch] = $this->platformWide(fn () => [QrCode::factory()->create(), ShopBranch::factory()->create()]);
        $this->actingAs($this->shop->owner);

        $this->delete("{$this->url}/{$foreignCode->public_id}")->assertNotFound();
        $this->get("{$this->url}/{$foreignCode->public_id}/download/png")->assertNotFound();
        $this->post($this->url, ['branch' => $foreignBranch->public_id])->assertSessionHasErrors('branch');
        $this->assertDatabaseHas('qr_codes', ['id' => $foreignCode->id, 'status' => 'active']);
    }
}
