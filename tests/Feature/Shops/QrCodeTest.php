<?php

namespace Tests\Feature\Shops;

use App\Enums\QrCodeStatus;
use App\Models\QrCode;
use App\Models\Shop;
use App\Support\QrImage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QrCodeTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private QrCode $code;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = Shop::factory()->create(['name' => 'Corner Prints']);
        $this->code = $this->platformWide(fn () => QrCode::factory()->for($this->shop)->create());
    }

    public function test_scanning_opens_the_right_shop(): void
    {
        $this->get("/p/{$this->code->token}")->assertRedirect()->assertHeader('X-Robots-Tag', 'noindex')
            ->assertDontSee($this->shop->owner->email)->assertDontSee($this->shop->public_id);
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

    public function test_scans_are_rate_limited(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->get('/p/'.str_repeat('A', 22));
        }

        $this->get("/p/{$this->code->token}")->assertStatus(429);
    }

    public function test_replacing_the_code_stops_the_old_one_at_once(): void
    {
        $other = $this->platformWide(fn () => QrCode::factory()->create());
        $this->actingAs($this->shop->owner)->post('/qr-code')->assertSessionHasNoErrors();

        $new = $this->platformWide(fn () => QrCode::query()->where('shop_id', $this->shop->id)->where('status', 'active')->sole());
        $this->assertNotSame($this->code->token, $new->token);
        $this->get("/p/{$this->code->token}")->assertNotFound();
        $this->get("/p/{$new->token}")->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['action' => 'qr_code.revoked', 'subject_public_id' => $this->code->public_id, 'actor_id' => $this->shop->owner_id]);
        $this->assertDatabaseHas('qr_codes', ['id' => $other->id, 'status' => 'active']);
    }

    public function test_the_code_can_be_downloaded_and_printed(): void
    {
        $this->get('/qr-code')->assertRedirect('/login');
        $this->actingAs($this->shop->owner);

        $this->get('/qr-code')->assertOk()->assertInertia(fn ($page) => $page->where('url', url("/p/{$this->code->token}")));
        $png = $this->get('/qr-code/download')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame([1200, 1200], array_slice((array) getimagesizefromstring((string) $png->getContent()), 0, 2));
        $this->get('/qr-code/poster')->assertOk()->assertInertia(fn ($page) => $page->component('Shop/QrPoster')->where('card.name', 'Corner Prints'));
        $this->assertSame(url("/p/{$this->code->token}"), app(QrImage::class)->url($this->code));
    }
}
