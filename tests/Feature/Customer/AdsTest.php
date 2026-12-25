<?php

namespace Tests\Feature\Customer;

use App\Models\Ad;
use App\Models\PlatformSetting;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PrintsDocuments;
use Tests\TestCase;

class AdsTest extends TestCase
{
    use PrintsDocuments, RefreshDatabase;

    private const GOOGLE = 'pagead2.googlesyndication.com';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->travelTo('2026-03-10 06:00:00');
        $this->openShop();
    }

    private function ad(array $values = []): Ad
    {
        $ad = new Ad;
        $ad->forceFill([
            'kind' => 'banner', 'name' => 'Cafe', 'image_path' => 'ads/x.webp', 'alt_text' => 'Tea', 'link_url' => 'https://cafe.example/',
            'width' => 600, 'height' => 200, 'starts_on' => '2026-03-01', 'is_active' => true, ...$values,
        ])->save();

        return $ad;
    }

    private function network(string $code = '<script>1</script>'): Ad
    {
        return $this->ad(['kind' => 'network', 'code' => $code, 'image_path' => null, 'link_url' => null, 'width' => 320, 'height' => 100]);
    }

    private function useGoogle(): void
    {
        PlatformSetting::current()->forceFill(['google_publisher' => 'ca-pub-1234567890123456', 'google_slot' => '1234567890'])->save();
    }

    /** @return array<string, mixed> */
    private function form(array $changes = []): array
    {
        return [
            'kind' => 'banner', 'name' => 'Cafe', 'image' => UploadedFile::fake()->image('a.png', 900, 300), 'alt_text' => 'Tea',
            'link_url' => 'https://cafe.example/', 'starts_on' => '2026-03-01', 'ends_on' => null, 'is_active' => 1, 'shops' => [], ...$changes,
        ];
    }

    public function test_only_running_ads_for_this_shop_are_shown(): void
    {
        $this->ad(['is_active' => false]);
        $this->ad(['starts_on' => '2026-03-11']);
        $this->ad(['ends_on' => '2026-03-09']);
        $elsewhere = $this->ad();
        $elsewhere->shops()->attach($other = Shop::factory()->create());
        $other->delete();
        $url = $this->scan();
        $this->get($url)->assertInertia(fn ($page) => $page->where('ad', null));

        $here = $this->ad(['ends_on' => '2026-03-10']);
        $here->shops()->attach($this->shop);
        $this->get($url)->assertInertia(fn ($page) => $page->where('ad.id', $here->public_id)->missing('ad.name'));
        $this->get('/print/finished')->assertInertia(fn ($page) => $page->where('ad', null));
    }

    public function test_views_and_clicks_are_counted_without_recording_anyone(): void
    {
        $ad = $this->ad();
        $this->post("/ads/{$ad->public_id}/view")->assertNoContent();
        $this->post("/ads/{$ad->public_id}/view")->assertNoContent();
        $this->get("/ads/{$ad->public_id}/open?url=https://evil.example")->assertRedirect('https://cafe.example/');

        $this->assertEquals([['ad_id' => $ad->id, 'date' => '2026-03-10', 'views' => 2, 'clicks' => 1]], DB::table('ad_daily_stats')->get()->map(fn ($row) => (array) $row)->all());

        $ad->forceFill(['is_active' => false])->save();
        $this->post("/ads/{$ad->public_id}/view")->assertNotFound();
        $this->get("/ads/{$ad->public_id}/open")->assertNotFound();
    }

    public function test_network_code_is_sealed_off_from_the_site(): void
    {
        $ad = $this->network('<script>steal()</script>');
        $url = $this->scan();

        // The page itself never contains the code, only the address of the frame.
        $this->get($url)->assertDontSee('steal()')->assertInertia(fn ($page) => $page->where('ad.kind', 'network')->missing('ad.code'));

        $frame = $this->get("/ads/{$ad->public_id}/frame")->assertOk()->assertSee('steal()', false);
        $policy = (string) $frame->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('sandbox allow-scripts', $policy);
        $this->assertStringNotContainsString('allow-same-origin', $policy);
        $this->assertStringNotContainsString('allow-top-navigation', $policy);
        $this->assertSame([], $frame->headers->getCookies());
        $this->get("/ads/{$ad->public_id}/open")->assertNotFound();
        $this->get("/ads/{$this->ad()->public_id}/frame")->assertNotFound();
    }

    public function test_google_is_never_on_a_page_with_documents(): void
    {
        $this->useGoogle();
        $this->get('/')->assertSee(self::GOOGLE)->assertHeader('Cache-Control', 'no-store, private');
        $this->get('/print/finished')->assertSee(self::GOOGLE);
        $this->get('/login')->assertDontSee(self::GOOGLE);

        $url = $this->scan();
        $page = $this->get($url)->assertOk()->assertDontSee(self::GOOGLE);
        $this->assertStringNotContainsString('strict-dynamic', (string) $page->headers->get('Content-Security-Policy'));
        // This browser can now reach files, so Google's code stays away everywhere.
        $this->get('/')->assertDontSee(self::GOOGLE);
        $this->get('/print/finished')->assertDontSee(self::GOOGLE);

        $this->forgetCookies();
        $this->actingAs($this->shop->owner)->get('/')->assertDontSee(self::GOOGLE);
    }

    public function test_google_pages_are_always_loaded_from_scratch(): void
    {
        $this->useGoogle();

        $this->get('/print/finished', ['X-Inertia' => 'true', 'X-Inertia-Version' => 'any'])->assertStatus(409)->assertHeader('X-Inertia-Location');
    }

    public function test_the_sellers_file_lists_google_and_other_networks(): void
    {
        $this->useGoogle();
        PlatformSetting::current()->forceFill(['ads_txt' => 'other.example, 42, DIRECT'])->save();

        $this->assertSame("google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0\nother.example, 42, DIRECT\n", $this->get('/ads.txt')->assertOk()->getContent());
    }

    public function test_the_master_admin_manages_ads(): void
    {
        $this->actingAs(User::factory()->masterAdmin()->create());
        $this->post('/admin/ads', $this->form(['link_url' => 'javascript:alert(1)', 'ends_on' => '2026-02-01']))->assertSessionHasErrors(['link_url', 'ends_on']);
        $this->post('/admin/ads', $this->form(['image' => UploadedFile::fake()->image('a.png', 300, 300)]))->assertSessionHasErrors('image');
        $this->post('/admin/ads', $this->form(['image' => UploadedFile::fake()->createWithContent('a.png', '<svg onload=alert(1)>')]))->assertSessionHasErrors('image');
        $this->assertSame([], Storage::disk('public')->allFiles());

        $this->post('/admin/ads', $this->form(['shops' => [$this->shop->public_id]]))->assertSessionHasNoErrors();
        $ad = Ad::query()->sole();
        $first = $ad->image_path;
        $this->assertSame([900, 300, 1], [$ad->width, $ad->height, $ad->shops()->count()]);
        Storage::disk('public')->assertExists($first);

        // Without a new image the old one stays. The kind cannot change.
        $this->put("/admin/ads/{$ad->public_id}", $this->form(['image' => null, 'name' => 'Cafe 2', 'kind' => 'network']))->assertSessionHasNoErrors();
        $this->assertSame([$first, 'Cafe 2', 'banner'], [$ad->refresh()->image_path, $ad->name, $ad->kind->value]);
        $this->put("/admin/ads/{$ad->public_id}", $this->form())->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($first);

        $this->post('/admin/ads', $this->form(['kind' => 'network', 'code' => '<b>x</b>', 'size' => '970x600']))->assertSessionHasErrors('size');
        $this->put('/admin/ads/networks', ['google_publisher' => '"><script>', 'google_slot' => ''])->assertSessionHasErrors(['google_publisher', 'google_slot']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ad.created']);
    }

    public function test_shops_cannot_manage_ads(): void
    {
        $ad = $this->ad();
        $this->actingAs($this->shop->owner);

        $this->get('/admin/ads')->assertForbidden();
        $this->post('/admin/ads', $this->form())->assertForbidden();
        $this->put("/admin/ads/{$ad->public_id}", $this->form())->assertForbidden();
        $this->put('/admin/ads/networks', [])->assertForbidden();
    }

    public function test_the_privacy_page_describes_the_settings_in_force(): void
    {
        $this->get('/privacy')->assertInertia(fn ($page) => $page->where('usesNetworks', false)->where('usesGoogle', false)->has('retention'));
        $this->network();
        $this->useGoogle();
        $this->get('/privacy')->assertInertia(fn ($page) => $page->where('usesNetworks', true)->where('usesGoogle', true));
    }
}
