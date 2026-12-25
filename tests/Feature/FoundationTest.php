<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_home_page_loads_with_security_headers(): void
    {
        $response = $this->withVite()->get('/');

        $response->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Home'));
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'same-origin');

        $policy = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("frame-ancestors 'none'", $policy);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $policy);
    }

    public function test_the_health_check_responds(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_unknown_pages_show_the_error_page(): void
    {
        $version = $this->get('/')->inertiaPage()['version'];

        $this->get('/missing')->assertNotFound()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Error')
            ->where('status', 404)
            ->where('appName', config('app.name'))
            ->version($version));
    }

    public function test_server_errors_do_not_reveal_details(): void
    {
        config(['app.debug' => false]);
        Route::middleware('web')->get('/boom', fn () => throw new \RuntimeException('secret detail'));

        $this->get('/boom')->assertStatus(500)->assertDontSee('secret detail');
        $this->getJson('/boom')->assertStatus(500)->assertDontSee('secret detail');
    }

    public function test_the_document_disk_is_private_and_has_no_route(): void
    {
        $root = realpath(dirname((string) config('filesystems.disks.documents.root')));
        $this->assertIsString($root);
        $this->assertStringStartsNotWith(public_path(), $root);
        $this->assertNotContains(config('filesystems.disks.documents.root'), config('filesystems.links'));

        foreach (Route::getRoutes() as $route) {
            $this->assertStringNotContainsString('storage/', $route->uri());
        }
    }

    public function test_document_files_are_readable_by_the_owner_only(): void
    {
        $root = sys_get_temp_dir().'/proxex-documents-'.uniqid();
        $disk = Storage::build([...config('filesystems.disks.documents'), 'root' => $root]);

        try {
            $disk->put('key/original', 'x');
            clearstatcache();
            $this->assertSame('0600', substr(sprintf('%o', fileperms("{$root}/key/original")), -4));
            $this->assertSame('0700', substr(sprintf('%o', fileperms("{$root}/key")), -4));
        } finally {
            $disk->deleteDirectory('key');
            rmdir($root);
        }
    }

    public function test_audit_details_reject_private_keys_at_any_depth(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(AuditLogger::class)->record('test', details: ['file' => ['original_name' => 'cv.pdf']]);
    }

    public function test_audit_logs_keep_staff_addresses_but_not_customer_addresses(): void
    {
        $audit = app(AuditLogger::class);

        $this->assertNull($audit->record('customer.event')->ip_address);
        $this->assertSame('127.0.0.1', $audit->record('staff.event', User::factory()->create())->ip_address);
    }
}
