<?php

namespace Tests\Feature\Tenancy;

use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\PrintFile;
use App\Models\PrintJob;
use App\Models\PrintOrder;
use App\Models\PrintOrderItem;
use App\Models\PrintSession;
use App\Models\QrCode;
use App\Models\Shop;
use App\Models\ShopBranch;
use App\Models\ShopEmployee;
use App\Support\AuditLogger;
use App\Tenancy\CrossShopWrite;
use App\Tenancy\MissingShopContext;
use App\Tenancy\ShopContext;
use App\Tenancy\ShopScope;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ShopIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Shop $shopA;

    private Shop $shopB;

    private ShopContext $context;

    protected function setUp(): void
    {
        parent::setUp();

        $this->context = app(ShopContext::class);
        $this->shopA = Shop::factory()->create();
        $this->shopB = Shop::factory()->create();
    }

    public function test_every_model_with_a_shop_id_is_scoped(): void
    {
        $checked = 0;

        foreach (glob(app_path('Models/*.php')) ?: [] as $path) {
            /** @var class-string<Model> $class */
            $class = 'App\\Models\\'.basename($path, '.php');
            $model = new $class;

            if (Schema::hasColumn($model->getTable(), 'shop_id')) {
                $this->assertArrayHasKey(ShopScope::class, $model->getGlobalScopes(), "{$class} is not scoped to a shop.");
                $checked++;
            }
        }

        $this->assertGreaterThanOrEqual(15, $checked);
    }

    public function test_reading_without_a_shop_context_fails(): void
    {
        $this->expectException(MissingShopContext::class);

        PrintOrder::query()->count();
    }

    public function test_writing_without_a_shop_context_fails(): void
    {
        $this->expectException(MissingShopContext::class);

        PrintOrder::factory()->for($this->shopA)->create();
    }

    public function test_a_shop_only_sees_its_own_records(): void
    {
        [$orderA, $orderB] = $this->platformWide(fn () => [
            PrintOrder::factory()->for($this->shopA)->create(),
            PrintOrder::factory()->for($this->shopB)->create(),
        ]);

        $this->context->enter($this->shopA);

        $this->assertSame([$orderA->id], PrintOrder::query()->pluck('id')->all());
        $this->assertNull(PrintOrder::query()->find($orderB->id));
        $this->assertNull((new PrintOrder)->resolveRouteBinding($orderB->public_id));
        $this->assertTrue($orderA->is((new PrintOrder)->resolveRouteBinding($orderA->public_id)));
    }

    public function test_the_shop_is_filled_in_from_the_context(): void
    {
        $this->context->enter($this->shopA);

        $code = QrCode::query()->create();

        $this->assertSame($this->shopA->id, $code->shop_id);
    }

    public function test_a_shop_cannot_create_records_for_another_shop(): void
    {
        $this->context->enter($this->shopA);
        $this->expectException(CrossShopWrite::class);

        PrintOrder::factory()->create(['shop_id' => $this->shopB->id]);
    }

    public function test_a_shop_cannot_update_or_delete_another_shops_record(): void
    {
        $branch = $this->platformWide(fn () => ShopBranch::factory()->for($this->shopB)->create());
        $this->context->enter($this->shopA);

        foreach ([fn () => $branch->update(['name' => 'Taken']), fn () => $branch->delete()] as $attempt) {
            try {
                $attempt();
                $this->fail('The write was not refused.');
            } catch (CrossShopWrite) {
                $this->assertDatabaseMissing('shop_branches', ['id' => $branch->id, 'name' => 'Taken']);
                $this->assertDatabaseHas('shop_branches', ['id' => $branch->id, 'deleted_at' => null]);
            }
        }
    }

    public function test_a_record_cannot_move_to_another_shop_even_platform_wide(): void
    {
        $branch = $this->platformWide(fn () => ShopBranch::factory()->for($this->shopA)->create());
        $this->expectException(CrossShopWrite::class);

        $this->platformWide(fn () => $branch->forceFill(['shop_id' => $this->shopB->id])->save());
    }

    public function test_the_previous_context_returns_after_a_nested_run_that_throws(): void
    {
        $this->context->enter($this->shopA);

        try {
            $this->context->runPlatformWide(fn () => throw new \RuntimeException('boom'));
        } catch (\RuntimeException) {
        }

        $this->assertSame($this->shopA->id, $this->context->shopId());
        $this->assertFalse($this->context->isPlatformWide());
    }

    public function test_the_context_does_not_leak_into_the_next_job(): void
    {
        config(['queue.default' => 'redis', 'queue.connections.redis.queue' => 'test-'.uniqid()]);
        ContextProbe::$seen = [];
        ContextProbe::dispatch($this->shopA->id);
        ContextProbe::dispatch(null);

        $this->artisan('queue:work', ['--stop-when-empty' => true])->run();

        $this->assertSame([$this->shopA->id, null], ContextProbe::$seen);
    }

    /** @return array<string, array{Closure(Shop, Shop): mixed}> */
    public static function crossShopLinks(): array
    {
        return [
            'order to branch' => [fn (Shop $a, Shop $b) => PrintOrder::factory()->for($a)->create([
                'branch_id' => ShopBranch::factory()->for($b)->create()->id,
            ])],
            'file to session' => [fn (Shop $a, Shop $b) => PrintFile::factory()->for($a)->create([
                'print_session_id' => PrintSession::factory()->for($b)->create()->id,
            ])],
            'file to order' => [fn (Shop $a, Shop $b) => PrintFile::factory()->for($a)->create([
                'print_order_id' => PrintOrder::factory()->for($b)->create()->id,
            ])],
            'item to file' => [fn (Shop $a, Shop $b) => PrintOrderItem::factory()->for($a)->create([
                'print_file_id' => PrintFile::factory()->for($b)->create()->id,
            ])],
            'job to order' => [fn (Shop $a, Shop $b) => PrintJob::factory()->for($a)->create([
                'print_order_id' => PrintOrder::factory()->for($b)->create()->id,
            ])],
            'session to QR code' => [fn (Shop $a, Shop $b) => PrintSession::factory()->for($a)->create([
                'qr_code_id' => QrCode::factory()->for($b)->create()->id,
            ])],
            'payment to order' => [fn (Shop $a, Shop $b) => Payment::factory()->for($a)->create([
                'print_order_id' => PrintOrder::factory()->for($b)->create()->id,
            ])],
            'employee to branch' => [fn (Shop $a, Shop $b) => ShopEmployee::factory()->for($a)->create([
                'branch_id' => ShopBranch::factory()->for($b)->create()->id,
            ])],
        ];
    }

    /** @param Closure(Shop, Shop): mixed $link */
    #[DataProvider('crossShopLinks')]
    public function test_the_database_itself_rejects_cross_shop_links(Closure $link): void
    {
        try {
            $this->platformWide(fn () => $link($this->shopA, $this->shopB));
            $this->fail('The database accepted a link between two shops.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('foreign key constraint fails', $e->getMessage());
        }
    }

    public function test_audit_logs_are_scoped_and_append_only(): void
    {
        $audit = app(AuditLogger::class);
        $audit->record('platform.event');
        $log = $audit->record('shop.event', shop: $this->shopA);

        $this->context->enter($this->shopB);
        $this->assertSame(0, AuditLog::query()->count());

        $this->context->enter($this->shopA);
        $this->assertSame(['shop.event'], AuditLog::query()->pluck('action')->all());

        $this->expectException(\LogicException::class);
        $log->delete();
    }
}
