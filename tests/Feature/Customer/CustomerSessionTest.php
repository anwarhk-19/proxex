<?php

namespace Tests\Feature\Customer;

use App\Enums\PrintSessionStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PrintsDocuments;
use Tests\TestCase;

class CustomerSessionTest extends TestCase
{
    use PrintsDocuments, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openShop();
    }

    public function test_scanning_creates_a_private_session_whose_token_is_not_stored(): void
    {
        $response = $this->get("/p/{$this->code->token}")->assertRedirect();
        $session = $this->printSession();
        $cookie = $response->getCookie("print_{$session->public_id}");

        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', (string) $cookie->getValue());
        $this->assertDatabaseMissing('print_sessions', ['token_hash' => $cookie->getValue()]);
        $this->assertSame(hash('sha256', (string) $cookie->getValue()), $session->token_hash);
        $this->assertStringNotContainsString((string) $cookie->getValue(), (string) $response->headers->get('Location'));
    }

    public function test_scanning_again_returns_to_the_same_session(): void
    {
        $first = $this->scan();

        $this->assertSame($first, $this->scan());
        $this->assertDatabaseCount('print_sessions', 1);
        $this->get($first)->assertOk()->assertInertia(fn ($page) => $page->component('Customer/Print')->where('draft', null));
    }

    public function test_the_address_alone_gives_no_access(): void
    {
        $url = $this->scan();
        $this->upload($url);
        $file = $this->latestFile();
        $this->forgetCookies();

        foreach ([['get', $url], ['delete', $url], ['post', "{$url}/files"], ['post', "{$url}/order"], ['delete', "{$url}/files/{$file->public_id}"]] as [$method, $address]) {
            $this->{$method}($address)->assertStatus(410);
        }
        $this->getJson("{$url}/files/{$file->public_id}/preview")->assertStatus(410);
        $this->assertTrue($this->latestFile()->isAccessible());
    }

    public function test_one_customer_cannot_reach_anothers_session_or_files(): void
    {
        $victim = $this->scan();
        $this->upload($victim);
        $file = $this->latestFile();
        $this->forgetCookies();

        $attacker = $this->scan();
        $this->assertNotSame($victim, $attacker);

        $this->get($victim)->assertStatus(410);
        // A valid session of their own does not help with someone else's file id.
        $this->getJson("{$attacker}/files/{$file->public_id}/preview")->assertNotFound();
        $this->put("{$attacker}/files/{$file->public_id}", $this->printOptions())->assertNotFound();
        $this->delete("{$attacker}/files/{$file->public_id}")->assertNotFound();
        $this->assertTrue($this->latestFile()->isAccessible());

        // Nor does putting their own token under the victim's cookie name.
        $attackerId = basename($attacker);
        $this->withCookie('print_'.basename($victim), $this->defaultCookies["print_{$attackerId}"]);
        $this->get($victim)->assertStatus(410);
    }

    public function test_an_expired_session_is_refused(): void
    {
        $url = $this->scan();
        $this->travel(121)->minutes();

        $this->get($url)->assertStatus(410)->assertInertia(fn ($page) => $page->component('Customer/Ended'));
        $this->artisan('proxex:erase-expired');
        $this->assertSame(PrintSessionStatus::Expired, $this->printSession()->status);
        $this->assertNotSame($url, $this->scan());
    }

    public function test_activity_extends_a_session_but_not_forever(): void
    {
        $url = $this->scan();

        for ($i = 0; $i < 6; $i++) {
            $this->travel(110)->minutes();
            $this->upload($url)->assertSessionHasNoErrors();
        }

        // 11 hours in: 60 minutes remain, enough for one more file. Then there is not.
        $this->travel(40)->minutes();
        $this->upload($url)->assertSessionHasErrors('file');
        $this->travel(21)->minutes();
        $this->get($url)->assertStatus(410);
    }

    public function test_leaving_deletes_everything_and_ends_the_session(): void
    {
        $url = $this->scan();
        $this->upload($url);
        $this->upload($url);

        $this->delete($url)->assertRedirect('/print/finished')->assertCookieExpired('print_'.basename($url));

        $this->get($url)->assertStatus(410);
        $this->get('/print/finished')->assertOk();
        $this->assertDatabaseMissing('print_files', ['status' => 'stored']);
        $this->assertSame(PrintSessionStatus::Closed, $this->printSession()->status);
    }

    public function test_a_closed_shop_starts_no_session_but_existing_customers_keep_control(): void
    {
        $url = $this->scan();
        $this->upload($url);
        $file = $this->latestFile();
        $this->shop->forceFill(['status' => 'suspended'])->save();

        $this->assertSame($url, $this->scan());
        $this->upload($url)->assertSessionHasErrors('file');
        $this->post("{$url}/order", ['total' => 200])->assertSessionHasErrors('order');
        $this->delete("{$url}/files/{$file->public_id}")->assertRedirect();
        $this->assertSame('deleted', $this->latestFile()->status->value);

        $this->forgetCookies();
        $this->get("/p/{$this->code->token}")->assertOk()->assertInertia(fn ($page) => $page->component('Customer/Closed'));
    }

    public function test_the_page_does_not_leak_shop_or_storage_details(): void
    {
        $url = $this->scan();
        $this->upload($url);
        $file = $this->latestFile();

        $this->get($url)->assertOk()
            ->assertDontSee((string) $file->storage_key)
            ->assertDontSee($this->shop->public_id)
            ->assertDontSee($this->shop->owner->email)
            ->assertHeader('X-Robots-Tag', 'noindex');
    }
}
