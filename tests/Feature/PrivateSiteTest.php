<?php

namespace Tests\Feature;

use App\Models\Title;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrivateSiteTest extends TestCase
{
    use RefreshDatabase;

    private Title $title;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cinema.private' => true]);
        $this->title = Title::create(['type' => 'movie', 'slug' => 'secret-film', 'name' => 'Тайный фильм', 'is_published' => true]);
    }

    public function test_site_is_private_unless_the_setting_says_otherwise(): void
    {
        $this->assertStringContainsString("env('SITE_PRIVATE', true)", file_get_contents(config_path('cinema.php')));
    }

    public function test_guest_gets_no_catalog_data_from_any_address(): void
    {
        $id = $this->title->id;
        foreach (['home', 'titles', "titles/{$id}", "titles/{$id}/seasons", "titles/{$id}/watch-options", 'search?q=film', 'genres', 'countries', 'countries/detect'] as $path) {
            $this->getJson("/api/v1/{$path}")->assertUnauthorized()->assertJsonPath('errors.0.code', 'UNAUTHENTICATED');
        }
        foreach (['/', '/catalog', $this->title->path(), "/titles/{$id}", '/movies/wrong-999', '/search', '/favorites', '/account'] as $path) {
            $this->get($path)->assertOk()->assertSee('data-private', false)->assertSee('noindex')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertDontSee('Тайный')->assertDontSee('static-page shell', false);
        }
        $this->get('/sitemap.xml')->assertNotFound();
        $this->get('/robots.txt')->assertOk()->assertDontSee('Sitemap');
    }

    public function test_registration_is_closed_but_login_works(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => 'a', 'email' => 'a@example.com', 'password' => 'password1', 'password_confirmation' => 'password1',
        ])->assertForbidden()->assertJsonPath('errors.0.code', 'REGISTRATION_CLOSED');
        $this->assertDatabaseCount('users', 0);

        $user = User::factory()->create();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
    }

    public function test_signed_in_user_sees_the_catalog(): void
    {
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/v1/titles')->assertOk()->assertSee('secret-film');
        $this->get('/catalog')->assertOk()->assertSee('Тайный фильм')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_public_mode_is_unchanged(): void
    {
        config(['cinema.private' => false]);
        $this->getJson('/api/v1/titles')->assertOk();
        $this->get('/catalog')->assertOk()->assertSee('Тайный фильм')->assertDontSee('data-private', false)->assertHeaderMissing('X-Robots-Tag');
    }
}
