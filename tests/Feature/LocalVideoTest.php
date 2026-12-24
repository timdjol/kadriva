<?php

namespace Tests\Feature;

use App\Domain\Video\SourceChecker;
use App\Domain\Video\SourceStatus;
use App\Filament\Resources\VideoSourceResource\Pages\ManageVideoSources;
use App\Models\Provider;
use App\Models\Title;
use App\Models\User;
use App\Models\VideoSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class LocalVideoTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    private Title $title;

    private Provider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir().'/kadriva-'.uniqid();
        File::makeDirectory($this->folder.'/videos', recursive: true);
        File::put($this->folder.'/videos/Дом.mp4', str_repeat('0123456789', 1024 * 1024));
        File::put($this->folder.'/videos/notes.txt', 'x');
        File::put($this->folder.'/secret.mp4', 'secret');
        config(['cinema.private' => true, 'video.files_path' => $this->folder.'/videos']);
        $this->title = Title::create(['type' => 'movie', 'slug' => 'dom', 'name' => 'Дом', 'is_published' => true]);
        $this->provider = Provider::create(['name' => 'Мои файлы', 'slug' => 'my-files']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    private function source(string $file = 'Дом.mp4'): VideoSource
    {
        return VideoSource::create(['title_id' => $this->title->id, 'provider_id' => $this->provider->id, 'mode' => 'FILE', 'url' => $file]);
    }

    public function test_file_plays_in_pieces_for_a_signed_in_user(): void
    {
        $url = '/media/'.$this->source()->id;
        $this->actingAs(User::factory()->create())->getJson("/api/v1/titles/{$this->title->id}/watch-options")
            ->assertOk()->assertJsonPath('data.current.mode', 'DIRECT')->assertJsonPath('data.current.url', $url);

        $total = 10 * 1024 * 1024;
        $chunk = 8 * 1024 * 1024;
        $first = $this->get($url, ['Range' => 'bytes=0-'])->assertStatus(206)->assertHeader('Content-Type', 'video/mp4')
            ->assertHeader('Content-Range', 'bytes 0-'.($chunk - 1)."/{$total}")->assertHeader('Content-Length', (string) $chunk);
        $this->assertStringContainsString('private', $first->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('public', $first->headers->get('Cache-Control'));

        $small = $this->get($url, ['Range' => 'bytes=11-14'])->assertStatus(206);
        $this->assertSame('1234', $small->streamedContent());
        $this->get($url, ['Range' => "bytes={$chunk}-"])->assertStatus(206)->assertHeader('Content-Range', "bytes {$chunk}-".($total - 1)."/{$total}");
        $this->get($url, ['Range' => "bytes={$total}-"])->assertStatus(416);
    }

    public function test_file_with_the_closed_suffix_plays_as_video(): void
    {
        File::put($this->folder.'/videos/Сад.webm.private', 'video');
        File::put($this->folder.'/videos/notes.txt.private', 'x');
        $url = '/media/'.$this->source('Сад.webm.private')->id;
        $this->get($url)->assertForbidden();
        $this->actingAs(User::factory()->create())->get($url)->assertOk()->assertHeader('Content-Type', 'video/webm');

        $this->expectException(ValidationException::class);
        $this->source('notes.txt.private');
    }

    public function test_file_is_closed_to_guests_drafts_and_the_public_site(): void
    {
        $source = $this->source();
        $url = "/media/{$source->id}";
        $this->get($url)->assertForbidden();

        $this->actingAs(User::factory()->create());
        $this->title->update(['is_published' => false]);
        $this->get($url)->assertNotFound();
        $this->title->update(['is_published' => true]);
        $source->forceFill(['is_active' => false])->saveQuietly();
        $this->get($url)->assertNotFound();
        $source->forceFill(['is_active' => true])->saveQuietly();
        $this->get($url)->assertOk();

        config(['cinema.private' => false]);
        $this->get($url)->assertForbidden();
        $this->getJson("/api/v1/titles/{$this->title->id}/watch-options")->assertJsonPath('data.current.mode', 'UNAVAILABLE');
    }

    public function test_only_playable_files_from_the_folder_are_accepted(): void
    {
        foreach (['../secret.mp4', $this->folder.'/secret.mp4', 'notes.txt', 'missing.mp4', ''] as $name) {
            try {
                $this->source($name);
                $this->fail("Accepted: {$name}");
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('url', $exception->errors());
            }
        }
        $other = VideoSource::create(['title_id' => $this->title->id, 'provider_id' => $this->provider->id, 'mode' => 'EXTERNAL', 'url' => 'https://example.com/a']);
        $this->actingAs(User::factory()->create())->get("/media/{$other->id}")->assertNotFound();
    }

    public function test_check_notices_a_removed_file(): void
    {
        $source = $this->source();
        $this->assertSame(SourceStatus::Ok, app(SourceChecker::class)->check($source));
        File::delete($this->folder.'/videos/Дом.mp4');
        $this->assertSame(SourceStatus::Broken, app(SourceChecker::class)->check($source));
    }

    public function test_admin_picks_a_file_in_the_panel_and_an_editor_cannot(): void
    {
        $data = ['title_id' => $this->title->id, 'provider_id' => $this->provider->id, 'mode' => 'FILE', 'file' => 'Дом.mp4', 'priority' => 100];
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        Livewire::test(ManageVideoSources::class)->callAction('create', $data)->assertHasNoActionErrors();
        $source = VideoSource::sole();
        $this->assertSame('Дом.mp4', $source->url);

        Livewire::test(ManageVideoSources::class)->callTableAction('edit', $source, ['priority' => 5])->assertHasNoTableActionErrors();
        $this->assertSame(['Дом.mp4', 5], [$source->fresh()->url, $source->fresh()->priority]);

        $this->actingAs(User::factory()->create(['role' => 'editor']));
        Livewire::test(ManageVideoSources::class)->callAction('create', $data)->assertHasActionErrors(['mode']);
    }
}
