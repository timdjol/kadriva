<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Title;
use App\Models\User;
use App\Models\WatchProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_deletes_the_account_with_all_personal_data(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = User::factory()->create(['name' => 'Секретное имя', 'email' => 'secret@example.com', 'country_code' => 'KG']);
        $other = User::factory()->create();
        $title = Title::create(['type' => 'movie', 'slug' => 'film', 'name' => 'Фильм', 'is_published' => true]);
        foreach ([$user, $other] as $person) {
            $person->favorites()->attach($title);
            WatchProgress::create(['user_id' => $person->id, 'title_id' => $title->id, 'position_seconds' => 1, 'duration_seconds' => 9, 'last_watched_at' => now()]);
            DB::table('sessions')->insert(['id' => "s{$person->id}", 'user_id' => $person->id, 'payload' => '', 'last_activity' => 1]);
        }
        $this->actingAs($admin);
        $user->update(['name' => 'Секретное имя 2']);
        $this->actingAs($user)->putJson('/api/v1/me/settings', ['country_code' => 'KZ'])->assertOk();
        $this->assertSame(2, AuditLog::where('auditable_id', $user->id)->count());

        $this->deleteJson('/api/v1/me', ['password' => 'password'])->assertOk();

        $this->assertGuest('web');
        $this->assertModelMissing($user);
        $this->assertSame([$other->id], DB::table('favorites')->pluck('user_id')->all());
        $this->assertSame([$other->id], WatchProgress::pluck('user_id')->all());
        $this->assertSame([$other->id], DB::table('sessions')->whereNotNull('user_id')->pluck('user_id')->all());

        $logs = AuditLog::where('auditable_type', User::class)->where('auditable_id', $user->id)->orderBy('id')->get();
        $this->assertSame([$admin->id, null], $logs->pluck('user_id')->all());
        $this->assertNotNull($logs[0]->ip_address);
        $this->assertNull($logs[1]->ip_address);
        $this->assertStringNotContainsString('ecret', DB::table('audit_logs')->get()->toJson());
    }

    public function test_deletion_needs_the_right_password_and_a_confirmed_email(): void
    {
        $this->deleteJson('/api/v1/me', ['password' => 'password'])->assertUnauthorized();

        $user = User::factory()->create();
        $this->actingAs($user)->deleteJson('/api/v1/me', ['password' => 'wrong'])
            ->assertUnprocessable()->assertJsonValidationErrorFor('password', 'errors.0.fields');

        $unverified = User::factory()->unverified()->create();
        $this->actingAs($unverified)->deleteJson('/api/v1/me', ['password' => 'password'])
            ->assertForbidden()->assertJsonPath('errors.0.code', 'EMAIL_NOT_VERIFIED');

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->deleteJson('/api/v1/me', ['password' => 'password'])
            ->assertForbidden()->assertJsonPath('errors.0.code', 'STAFF_ACCOUNT');

        $this->assertDatabaseCount('users', 3);
    }

    public function test_form_errors_are_in_russian(): void
    {
        app()->setLocale('ru');
        User::factory()->create(['email' => 'taken@example.com']);

        $fields = $this->postJson('/api/v1/auth/register', [
            'email' => 'taken@example.com', 'password' => 'password1', 'password_confirmation' => 'other',
        ])->assertUnprocessable()->json('errors.0.fields');

        $this->assertSame([
            'name' => ['Заполните поле «Имя».'],
            'email' => ['Этот email уже зарегистрирован.'],
            'password' => ['Пароли не совпадают.'],
        ], $fields);
    }
}
