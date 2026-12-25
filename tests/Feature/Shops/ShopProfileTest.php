<?php

namespace Tests\Feature\Shops;

use App\Enums\EmployeePermission;
use App\Models\Shop;
use App\Models\ShopEmployee;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShopProfileTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->shop = Shop::factory()->create();
        $this->url = "/shops/{$this->shop->public_id}/profile";
    }

    public function test_an_owner_edits_the_profile_but_not_status_or_ownership(): void
    {
        $this->actingAs($this->shop->owner)->put($this->url, [
            'name' => 'New name', 'timezone' => 'Asia/Dubai', 'brand_color' => '#0a7f5a',
            'status' => 'suspended', 'owner_id' => 999, 'slug' => 'taken',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('shops', [
            'id' => $this->shop->id, 'name' => 'New name', 'timezone' => 'Asia/Dubai',
            'status' => 'active', 'owner_id' => $this->shop->owner_id, 'slug' => $this->shop->slug,
        ]);
    }

    public function test_bad_values_are_refused(): void
    {
        $this->actingAs($this->shop->owner)->put($this->url, [
            'name' => '', 'timezone' => 'Mars/Base', 'brand_color' => 'red;}', 'phone' => 'javascript:1',
        ])->assertSessionHasErrors(['name', 'timezone', 'brand_color', 'phone']);
    }

    public function test_employees_cannot_edit_the_profile_whatever_their_permissions(): void
    {
        $employee = $this->platformWide(fn () => ShopEmployee::factory()->for($this->shop)->allowedTo(...EmployeePermission::cases())->create());
        $this->actingAs($employee->user);

        $this->get($this->url)->assertForbidden();
        $this->put($this->url, ['name' => 'X', 'timezone' => 'UTC'])->assertForbidden();
        $this->post("{$this->url}/logo", ['logo' => UploadedFile::fake()->image('logo.png')])->assertForbidden();
        $this->delete("{$this->url}/logo")->assertForbidden();
    }

    public function test_a_logo_is_redrawn_resized_and_replaced(): void
    {
        $this->actingAs($this->shop->owner);
        $image = (string) UploadedFile::fake()->image('logo.jpg', 1600, 800)->get();

        $this->post("{$this->url}/logo", ['logo' => UploadedFile::fake()->createWithContent('logo.jpg', $image.'<?php echo "hidden";')])
            ->assertSessionHasNoErrors();
        $first = (string) $this->shop->refresh()->logo_path;
        $stored = (string) Storage::disk('public')->get($first);
        $this->assertStringNotContainsString('hidden', $stored);
        $this->assertSame([512, 256, IMAGETYPE_PNG], array_slice((array) getimagesizefromstring($stored), 0, 3));

        $this->post("{$this->url}/logo", ['logo' => UploadedFile::fake()->image('new.png')]);
        Storage::disk('public')->assertMissing($first);

        $this->delete("{$this->url}/logo");
        $this->assertNull($this->shop->refresh()->logo_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_files_that_are_not_safe_images_are_refused(): void
    {
        $this->actingAs($this->shop->owner);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
        // A valid PNG header that claims 50,000 x 50,000 pixels.
        $bomb = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NNC5', 50000, 50000, 8, 2, 0, 0, 0).pack('N', 0);

        foreach (['logo.svg' => $svg, 'logo.png' => '<?php echo 1;', 'bomb.png' => $bomb] as $name => $contents) {
            $this->post("{$this->url}/logo", ['logo' => UploadedFile::fake()->createWithContent($name, $contents)])
                ->assertSessionHasErrors('logo');
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
