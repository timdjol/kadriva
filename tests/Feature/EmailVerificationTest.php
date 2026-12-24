<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPassword;
use App\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function link(User $user): string
    {
        return (new VerifyEmail)->toMail($user)->actionUrl;
    }

    public function test_registration_sends_a_letter_in_russian(): void
    {
        Notification::fake();
        app()->setLocale('ru');

        $this->postJson('/api/v1/auth/register', [
            'name' => 'Иван', 'email' => 'ivan@example.com', 'password' => 'password123', 'password_confirmation' => 'password123',
        ])->assertCreated()->assertJsonPath('data.email_verified', false);

        Notification::assertSentTo($user = User::sole(), VerifyEmail::class);
        $this->assertSame('Подтвердите email', (new VerifyEmail)->toMail($user)->subject);
        $this->assertSame('Сброс пароля', (new ResetPassword('token'))->toMail($user)->subject);
        $html = (string) (new VerifyEmail)->toMail($user)->render();
        $this->assertStringContainsString('Подтвердить email', $html);
        $this->assertStringContainsString('Если кнопка', $html);
        foreach (['Hello', 'Regards', 'If you', 'All rights'] as $english) {
            $this->assertStringNotContainsString($english, $html);
        }
    }

    public function test_link_verifies_without_login_and_on_any_host(): void
    {
        $user = User::factory()->unverified()->create();
        $link = $this->link($user);

        $this->get(str_replace(url('/'), 'http://kadriva.example', $link))->assertRedirectContains('/account?email=verified');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->get($link)->assertRedirect('/account?email=verified');
    }

    public function test_forged_expired_and_outdated_links_are_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();
        $link = $this->link($user);

        $this->get(str_replace("/{$user->id}/", "/{$other->id}/", $link))->assertRedirect('/account?email=invalid');
        $this->get(strtok($link, '?'))->assertRedirect('/account?email=invalid');

        $this->travel(25)->hours();
        $this->get($link)->assertRedirect('/account?email=invalid');
        $this->travelBack();

        $user->update(['email' => 'new@example.com']);
        $this->get($link)->assertRedirect('/account?email=invalid');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->assertFalse($other->fresh()->hasVerifiedEmail());
    }

    public function test_letter_can_be_requested_again_but_not_too_often(): void
    {
        Notification::fake();
        $url = '/api/v1/auth/email/verification-notification';
        $this->postJson($url)->assertUnauthorized();

        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->postJson($url)->assertOk();
        $this->postJson($url)->assertTooManyRequests();
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);

        $this->actingAs($verified = User::factory()->create())->postJson($url)->assertOk();
        Notification::assertNotSentTo($verified, VerifyEmail::class);
    }

    public function test_changing_the_address_requires_a_new_confirmation(): void
    {
        $user = User::factory()->create();
        $user->update(['name' => 'Новое имя']);
        $this->assertTrue($user->hasVerifiedEmail());

        $user->update(['email' => 'new@example.com']);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_password_reset_confirms_the_address(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
        Notification::assertSentTo($user, ResetPassword::class);

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => Password::createToken($user), 'email' => $user->email, 'password' => 'newpassword', 'password_confirmation' => 'newpassword',
        ])->assertOk();
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }
}
