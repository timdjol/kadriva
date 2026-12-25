<?php

namespace Tests\Feature;

use App\Domain\Video\VideoMode;
use App\Filament\Resources\AuditLogResource\Pages\ManageAuditLogs;
use App\Filament\Resources\TitleResource\Pages\ManageTitles;
use App\Filament\Resources\VideoSourceResource\Pages\ManageVideoSources;
use App\Models\AuditLog;
use App\Models\Provider;
use App\Models\Title;
use App\Models\User;
use App\Models\VideoSource;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private Title $title;

    private Provider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->title = Title::create(['type' => 'movie', 'slug' => 'film', 'name' => 'Фильм', 'is_published' => true]);
        $this->provider = Provider::create(['name' => 'Партнёр', 'slug' => 'partner']);
    }

    private function signIn(string $role): User
    {
        $this->actingAs($user = User::factory()->create(['role' => $role]));

        return $user;
    }

    private function source(array $data = []): array
    {
        return $data + [
            'title_id' => $this->title->id, 'provider_id' => $this->provider->id, 'mode' => 'DIRECT',
            'url' => 'https://example.com/video.mp4', 'countries' => ['KG', 'KZ'], 'audio_languages' => ['ru', 'ky'],
            'subtitle_languages' => ['en'], 'legal_basis' => 'Договор № 1', 'legal_confirmed' => true, 'priority' => 10, 'is_active' => true,
        ];
    }

    public function test_admin_creates_direct_source_and_confirmation_is_recorded(): void
    {
        $admin = $this->signIn('admin');

        Livewire::test(ManageVideoSources::class)
            ->callAction(CreateAction::class, $this->source(['legal_confirmed' => false]))
            ->assertHasFormErrors(['legal_confirmed'])
            ->assertSuccessful();
        $this->assertDatabaseCount('video_sources', 0);

        Livewire::test(ManageVideoSources::class)
            ->callAction(CreateAction::class, $this->source())
            ->assertHasNoFormErrors();

        $source = VideoSource::sole();
        $this->assertSame(['KG', 'KZ'], $source->countries);
        $this->assertSame(['ru', 'ky'], $source->audio_languages);
        $this->assertSame($admin->id, $source->legal_confirmed_by);
        $this->assertNotNull($source->legal_confirmed_at);
    }

    public function test_embed_host_outside_allowlist_is_a_form_error(): void
    {
        $this->signIn('admin');
        config(['video.embed_hosts' => ['player.example.com']]);

        Livewire::test(ManageVideoSources::class)
            ->callAction(CreateAction::class, $this->source(['mode' => 'EMBED']))
            ->assertHasFormErrors(['url']);
    }

    public function test_editor_manages_links_but_not_playback_on_site(): void
    {
        $direct = VideoSource::create($this->source());
        $this->signIn('editor');

        Livewire::test(ManageVideoSources::class)
            ->assertActionHidden(TestAction::make(EditAction::class)->table($direct))
            ->callAction(CreateAction::class, $this->source())
            ->assertHasFormErrors(['mode']);

        Livewire::test(ManageVideoSources::class)
            ->callAction(CreateAction::class, $this->source(['mode' => 'EXTERNAL', 'legal_basis' => null]))
            ->assertHasNoFormErrors();
        $this->assertNull(VideoSource::firstWhere('mode', VideoMode::External)->legal_confirmed_by);

        $this->expectException(ValidationException::class);
        $direct->update(['url' => 'https://example.com/other.mp4']);
    }

    public function test_editing_direct_source_requires_new_confirmation(): void
    {
        $source = VideoSource::create($this->source());
        $this->signIn('admin');

        Livewire::test(ManageVideoSources::class)
            ->callAction(TestAction::make(EditAction::class)->table($source), ['priority' => 5])
            ->assertHasFormErrors(['legal_confirmed']);
        Livewire::test(ManageVideoSources::class)
            ->callAction(TestAction::make(EditAction::class)->table($source), ['priority' => 5, 'legal_confirmed' => true])
            ->assertHasNoFormErrors();

        $this->assertSame(5, $source->fresh()->priority);
        $this->assertNotNull($source->fresh()->legal_confirmed_by);
    }

    public function test_title_form_rejects_images_blocked_by_csp_and_duplicate_tmdb_id(): void
    {
        $this->signIn('editor');
        $this->title->update(['tmdb_id' => 5]);
        $data = ['name' => 'Новый', 'slug' => 'novyj', 'type' => 'movie', 'rating' => 0, 'popularity' => 0];

        Livewire::test(ManageTitles::class)
            ->callAction(CreateAction::class, $data + ['poster_url' => 'https://example.com/a.jpg', 'tmdb_id' => 5])
            ->assertHasFormErrors(['poster_url', 'tmdb_id']);

        Livewire::test(ManageTitles::class)
            ->callAction(CreateAction::class, $data + [
                'poster_url' => 'https://image.tmdb.org/t/p/w500/a.jpg', 'original_name' => 'New', 'runtime_minutes' => 90,
            ])->assertHasNoFormErrors();
        $this->assertDatabaseHas('titles', ['slug' => 'novyj', 'original_name' => 'New', 'runtime_minutes' => 90]);

        // Covers stored on the site itself are allowed by the policy too.
        Livewire::test(ManageTitles::class)
            ->callAction(CreateAction::class, ['name' => 'Свой', 'slug' => 'svoj', 'poster_url' => config('app.url').'/covers/a.jpg'] + $data)
            ->assertHasNoFormErrors();
        $this->assertDatabaseHas('titles', ['name' => 'Свой', 'poster_url' => config('app.url').'/covers/a.jpg']);
    }

    public function test_audit_log_shows_only_changed_fields(): void
    {
        $this->signIn('admin');
        $this->title->update(['name' => 'Новое', 'is_published' => true]);

        $log = AuditLog::sole();
        $this->assertSame('Фильм', $log->changes()['old']['name']);
        $this->assertEmpty(array_diff(array_keys($log->changes()['new']), ['name', 'updated_at']));

        Livewire::test(ManageAuditLogs::class)
            ->assertCanSeeTableRecords([$log])
            ->mountAction(TestAction::make('view')->table($log))
            ->assertMountedActionModalSee('Новое');
    }

    public function test_pages_respect_roles(): void
    {
        $this->signIn('editor');
        foreach (['audit-logs', 'providers', 'users', 'tmdb-imports'] as $page) {
            $this->get('/admin/'.$page)->assertForbidden();
        }
        foreach (['', '/titles', '/video-sources', '/seasons', '/episodes', '/collections', '/genres'] as $page) {
            $this->get('/admin'.$page)->assertOk();
        }

        $this->get('/admin')->assertDontSee('Задач в очереди');

        $this->signIn('admin');
        $this->get('/admin')->assertSee('Задач в очереди');
        foreach (['', '/audit-logs', '/providers', '/users'] as $page) {
            $this->get('/admin'.$page)->assertOk();
        }
    }
}
