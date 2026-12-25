<?php

namespace Tests\Feature\Shops;

use App\Models\Shop;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = Shop::factory()->create();
        $this->actingAs($this->shop->owner);
    }

    public function test_the_shops_details_can_be_changed_and_nothing_else(): void
    {
        $other = Shop::factory()->create(['name' => 'Other']);
        $details = ['name' => 'New name', 'phone' => '+91 98765 43210', 'address' => '1 Main Road', 'accepts_files' => false];

        $this->put('/settings', [...$details, 'owner_id' => $other->owner_id, 'id' => $other->id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('shops', ['id' => $this->shop->id, 'owner_id' => $this->shop->owner_id, ...$details]);
        $this->assertDatabaseHas('shops', ['id' => $other->id, 'name' => 'Other']);

        $this->put('/settings', [...$details, 'phone' => 'javascript:alert(1)'])->assertSessionHasErrors('phone');
        $this->put('/settings', [...$details, 'name' => ''])->assertSessionHasErrors('name');
    }

    public function test_the_allowed_deletion_times_can_be_chosen(): void
    {
        $this->put('/settings/deletion', ['after_print_minutes' => 2, 'unprinted_minutes' => 60])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('privacy_settings', ['id' => 1, 'after_print_minutes' => 2, 'unprinted_minutes' => 60]);

        // Saving the same values again records nothing.
        $this->put('/settings/deletion', ['after_print_minutes' => 2, 'unprinted_minutes' => 60]);
        $log = DB::table('audit_logs')->where('action', 'privacy.retention_changed')->sole();
        $this->assertSame($this->shop->owner_id, $log->actor_id);
        $this->assertEquals(['from' => ['after_print_minutes' => 1, 'unprinted_minutes' => 30], 'to' => ['after_print_minutes' => 2, 'unprinted_minutes' => 60]], json_decode($log->details, true));
    }

    #[TestWith([0, 30])]
    #[TestWith([3, 30])]
    #[TestWith([-1, 30])]
    #[TestWith(['', 30])]
    #[TestWith([1, 0])]
    #[TestWith([1, 45])]
    #[TestWith([1, 1440])]
    #[TestWith([1, null])]
    public function test_other_deletion_times_are_refused_by_the_server(mixed $after, mixed $unprinted): void
    {
        $this->put('/settings/deletion', ['after_print_minutes' => $after, 'unprinted_minutes' => $unprinted])->assertSessionHasErrors();

        $this->assertDatabaseHas('privacy_settings', ['id' => 1, 'after_print_minutes' => 1, 'unprinted_minutes' => 30]);
    }

    public function test_the_fixed_privacy_rules_cannot_be_sent(): void
    {
        $before = (array) DB::table('privacy_settings')->first();
        $this->put('/settings/deletion', ['after_print_minutes' => 1, 'unprinted_minutes' => 30, 'shop_can_download' => true, 'shop_can_delete' => true, 'customer_can_delete' => false]);

        $this->assertSame($before, (array) DB::table('privacy_settings')->first());
    }

    public function test_visitors_cannot_open_or_change_settings(): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        $this->get('/settings')->assertRedirect('/login');
        $this->put('/settings', ['name' => 'x'])->assertRedirect('/login');
        $this->put('/settings/deletion', ['after_print_minutes' => 2, 'unprinted_minutes' => 60])->assertRedirect('/login');
        $this->assertDatabaseHas('privacy_settings', ['after_print_minutes' => 1]);
    }
}
