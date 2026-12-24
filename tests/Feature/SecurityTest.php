<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Title;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_is_rate_limited_but_session_check_is_not(): void
    {
        $credentials = ['email' => 'nobody@example.com', 'password' => 'wrong-password'];
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/v1/auth/login', $credentials)->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', $credentials)
            ->assertTooManyRequests()
            ->assertJsonPath('errors.0.code', 'RATE_LIMITED');
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_only_admin_panel_allows_runtime_evaluation(): void
    {
        $admin = $this->get('/admin/login')->assertOk()->headers->get('Content-Security-Policy');
        $public = $this->get('/')->assertOk()->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("'unsafe-eval'", $admin);
        $this->assertStringNotContainsString("'unsafe-eval'", $public);
    }

    public function test_audit_log_never_contains_secrets(): void
    {
        $user = User::factory()->create(['role' => 'admin']);
        $this->actingAs($user);

        $user->update(['name' => 'Новое имя', 'password' => 'another-password']);

        $log = AuditLog::sole();
        $this->assertSame('Новое имя', $log->new_values['name']);
        $this->assertSame('[изменено]', $log->new_values['password']);
        $this->assertArrayNotHasKey('password', $log->old_values);
        $this->assertArrayNotHasKey('remember_token', $log->old_values);
        $this->assertArrayNotHasKey('remember_token', $log->new_values);
    }

    public function test_token_rotation_and_watch_progress_are_not_audited(): void
    {
        $user = User::factory()->create();
        $title = Title::create(['type' => 'movie', 'slug' => 'film', 'name' => 'Фильм', 'is_published' => true]);
        $this->actingAs($user);

        $user->forceFill(['remember_token' => 'rotated'])->save();
        $this->putJson("/api/v1/me/progress/{$title->id}", ['position_seconds' => 20, 'duration_seconds' => 300])->assertOk();

        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_csp_lets_the_hls_library_play_streams(): void
    {
        $policy = $this->get('/up')->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("media-src 'self' https: blob:;", $policy);
        $this->assertStringContainsString("worker-src 'self' blob:;", $policy);
    }
}
