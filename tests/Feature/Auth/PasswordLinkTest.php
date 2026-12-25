<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\AccountInvitation;
use App\Notifications\ResetPassword;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Redis;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Mailer\SentMessage;
use Tests\TestCase;

class PasswordLinkTest extends TestCase
{
    use RefreshDatabase;

    private function token(User $user, string $broker): string
    {
        /** @var PasswordBroker $passwords */
        $passwords = Password::broker($broker);

        return $passwords->createToken($user);
    }

    private function submit(string $url, User $user, string $token): TestResponse
    {
        return $this->post($url, [
            'email' => $user->email, 'token' => $token,
            'password' => 'a brand new secret', 'password_confirmation' => 'a brand new secret',
        ]);
    }

    public function test_the_reset_form_answers_the_same_for_unknown_addresses(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $known = $this->post('/forgot-password', ['email' => $user->email])->assertSessionHasNoErrors();
        $notice = session('notice');
        $this->post('/forgot-password', ['email' => 'nobody@example.com'])->assertSessionHasNoErrors()
            ->assertStatus($known->getStatusCode())->assertSessionHas('notice', $notice);

        Notification::assertCount(1);
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $mail) use ($user): bool {
            $link = $mail->toMail($user)->actionUrl;

            return $this->get($link)->assertOk()->inertiaPage()['component'] === 'Auth/SetPassword';
        });
    }

    public function test_both_emails_survive_the_real_queue_and_stay_encrypted_in_it(): void
    {
        $queue = 'test-'.uniqid();
        config(['queue.default' => 'redis', 'queue.connections.redis.queue' => $queue]);
        $user = User::factory()->create();

        $user->notify(new AccountInvitation('invitation-token', 'Corner Prints'));
        $user->notify(new ResetPassword('reset-token'));

        $waiting = implode('', Redis::connection()->lrange("queues:{$queue}", 0, -1));
        $this->assertNotSame('', $waiting);
        $this->assertStringNotContainsString('invitation-token', $waiting);
        $this->assertStringNotContainsString('reset-token', $waiting);

        $this->artisan('queue:work', ['--stop-when-empty' => true, '--tries' => 1])->run();

        /** @var ArrayTransport $transport */
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $sent = $transport->messages()->map(fn (SentMessage $message) => $message->getOriginalMessage()->getTextBody())->implode('');
        $this->assertStringContainsString('/invitation/invitation-token', $sent);
        $this->assertStringContainsString('/reset-password/reset-token', $sent);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_a_reset_link_works_once(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        $token = $this->token($user, 'users');

        $this->submit('/reset-password', $user, $token)->assertRedirect('/login');
        $this->assertTrue(Auth::validate(['email' => $user->email, 'password' => 'a brand new secret']));
        $this->assertNotNull($user->fresh()?->email_verified_at);

        $this->submit('/reset-password', $user, $token)->assertSessionHasErrors('email');
    }

    public function test_links_expire(): void
    {
        $user = User::factory()->create();
        $reset = $this->token($user, 'users');
        $invitation = $this->token($user, 'invitations');

        $this->travel(61)->minutes();
        $this->submit('/reset-password', $user, $reset)->assertSessionHasErrors('email');

        $this->travel(72)->hours();
        $this->submit('/invitation', $user, $invitation)->assertSessionHasErrors('email');
    }

    public function test_reset_and_invitation_links_are_not_interchangeable(): void
    {
        $user = User::factory()->create();

        $this->submit('/invitation', $user, $this->token($user, 'users'))->assertSessionHasErrors('email');
        $this->submit('/reset-password', $user, $this->token($user, 'invitations'))->assertSessionHasErrors('email');
    }

    public function test_an_unused_invitation_dies_once_the_account_has_a_password(): void
    {
        $user = User::factory()->employee()->create(['email_verified_at' => null]);
        $invitation = $this->token($user, 'invitations');

        $this->submit('/reset-password', $user, $this->token($user, 'users'))->assertRedirect('/login');

        $this->submit('/invitation', $user, $invitation)->assertSessionHasErrors('email');
    }

    public function test_the_invitation_email_links_to_the_invitation_page(): void
    {
        $user = User::factory()->employee()->create();
        $mail = (new AccountInvitation('abc', 'Corner Prints'))->toMail($user);

        $this->assertStringContainsString('/invitation/abc', $mail->actionUrl);
        $this->assertStringContainsString('72 hours', implode(' ', $mail->outroLines));
    }
}
