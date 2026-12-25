<?php

namespace Tests\Feature;

use App\Jobs\ImportTmdbTitle;
use App\Models\Title;
use App\Models\TmdbImport;
use App\Models\User;
use App\Services\Tmdb\TmdbClient;
use App\Services\Tmdb\TmdbSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use RuntimeException;
use Tests\TestCase;

class TmdbSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.tmdb.token' => null, 'services.tmdb.key' => 'secret-key', 'services.tmdb.refresh_days' => 7]);
        Http::preventStrayRequests();
        Sleep::fake();
    }

    public function test_sync_queues_unique_titles_and_skips_fresh_ones(): void
    {
        Queue::fake();
        Http::fake([
            '*/trending/movie/week*' => Http::response(['results' => [['id' => 1], ['id' => 2]]]),
            '*/movie/popular*' => Http::response(['results' => [['id' => 2], ['id' => 3], ['id' => 4], ['id' => 9, 'adult' => true]]]),
        ]);
        Title::create(['type' => 'movie', 'slug' => 'a', 'name' => 'A', 'tmdb_id' => 3, 'imported_at' => now()->subDay()]);
        Title::create(['type' => 'movie', 'slug' => 'b', 'name' => 'B', 'tmdb_id' => 4, 'imported_at' => now()->subDays(8)]);

        $this->artisan('tmdb:sync', ['--type' => 'movie', '--pages' => 1])->assertSuccessful();
        Queue::assertPushed(ImportTmdbTitle::class, 3);
        $this->assertEqualsCanonicalizing([1, 2, 4], TmdbImport::pluck('tmdb_id')->all());

        $this->artisan('tmdb:sync', ['--type' => 'movie', '--pages' => 1])->assertSuccessful();
        Queue::assertPushed(ImportTmdbTitle::class, 3);
    }

    public function test_job_records_success_and_permanent_failure(): void
    {
        Http::fake([
            '*/movie/1?*' => Http::response(['id' => 1, 'title' => 'Фильм', 'overview' => 'Текст', 'poster_path' => '/p', 'backdrop_path' => '/b']),
            '*/movie/2?*' => Http::response(['status_message' => 'Not found'], 404),
        ]);

        app(TmdbSync::class)->queue(1, 'movie', true);
        app(TmdbSync::class)->queue(2, 'movie');

        $done = TmdbImport::firstWhere('tmdb_id', 1);
        $this->assertSame(TmdbImport::DONE, $done->status);
        $this->assertTrue($done->title->is_published);
        $failed = TmdbImport::firstWhere('tmdb_id', 2);
        $this->assertSame(TmdbImport::FAILED, $failed->status);
        $this->assertStringContainsString('404', $failed->error);
        Http::assertSentCount(2);
    }

    public function test_client_retries_rate_limit_and_hides_key_on_connection_error(): void
    {
        Http::fake(['*/movie/popular*' => Http::sequence()
            ->push([], 429, ['Retry-After' => '2'])
            ->push(['results' => [['id' => 1]]])]);
        $this->assertSame([1], app(TmdbClient::class)->popularIds('movie'));

        Http::fake(['*/tv/popular*' => fn () => throw new ConnectionException('timeout for https://api.themoviedb.org/3/tv/popular?api_key=secret-key')]);
        try {
            app(TmdbClient::class)->popularIds('series');
            $this->fail('Exception expected');
        } catch (RuntimeException $exception) {
            $this->assertStringNotContainsString('secret-key', (string) $exception);
        }
    }

    public function test_import_page_is_for_admins_only(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'editor']))->get('/admin/tmdb-imports')->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/admin/tmdb-imports')->assertOk();
    }
}
