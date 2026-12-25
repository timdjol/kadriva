<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\Title;
use App\Models\User;
use App\Models\WatchProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    private function title(string $slug, bool $published = true): Title
    {
        return Title::create(['type' => 'movie', 'slug' => $slug, 'name' => $slug, 'is_published' => $published]);
    }

    public function test_repeated_requests_do_not_query_the_catalog(): void
    {
        $this->title('film');
        $first = $this->getJson('/api/v1/home')->assertOk()->json();

        DB::enableQueryLog();
        $this->assertSame($first, $this->getJson('/api/v1/home')->assertOk()->json());
        $this->assertEmpty(DB::getQueryLog());
    }

    public function test_editing_is_visible_at_once(): void
    {
        $title = $this->title('film');
        $this->getJson('/api/v1/home')->assertJsonPath('data.hero.name', 'film');

        $title->update(['name' => 'Новое имя']);
        $this->getJson('/api/v1/home')->assertJsonPath('data.hero.name', 'Новое имя');

        $collection = Collection::create(['name' => 'Подборка', 'slug' => 'set', 'is_published' => true]);
        $collection->titles()->attach($title, ['position' => 1]);
        $this->assertContains('Подборка', $this->getJson('/api/v1/home')->json('data.sections.*.title'));

        $title->update(['is_published' => false]);
        $this->getJson('/api/v1/home')->assertJsonPath('data.hero', null)->assertJsonPath('data.sections', []);
    }

    public function test_personal_progress_never_reaches_other_visitors(): void
    {
        $title = $this->title('film');
        $user = User::factory()->create();
        WatchProgress::create([
            'user_id' => $user->id, 'title_id' => $title->id, 'position_seconds' => 50, 'duration_seconds' => 100, 'last_watched_at' => now(),
        ]);

        $this->actingAs($user)->getJson('/api/v1/home')
            ->assertJsonPath('data.sections.0.title', 'Продолжить просмотр')
            ->assertJsonPath('data.continue_watching.0.progress_percent', 50);

        $this->actingAs(User::factory()->create())->getJson('/api/v1/home')
            ->assertJsonPath('data.sections.0.title', 'Популярное')
            ->assertJsonPath('data.continue_watching', []);
    }
}
