<?php

namespace Tests\Feature;

use App\Domain\Video\SourceChecker;
use App\Domain\Video\SourceStatus;
use App\Domain\Video\VideoMode;
use App\Jobs\CheckVideoSource;
use App\Models\Provider;
use App\Models\Title;
use App\Models\VideoSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SourceCheckerTest extends TestCase
{
    use RefreshDatabase;

    private function source(string $url): VideoSource
    {
        $title = Title::firstOrCreate(['slug' => 'film'], ['type' => 'movie', 'name' => 'Фильм']);
        $provider = Provider::firstOrCreate(['slug' => 'demo'], ['name' => 'Demo']);

        return VideoSource::create(['title_id' => $title->id, 'provider_id' => $provider->id, 'mode' => VideoMode::External, 'url' => $url]);
    }

    private function check(string $url): SourceStatus
    {
        $checker = new SourceChecker(fn (string $host) => $host === 'internal.test' ? ['10.0.0.5'] : ['93.184.216.34']);

        return $checker->check($this->source($url));
    }

    public function test_statuses_are_mapped_and_saved(): void
    {
        Http::fake([
            'a.test/ok' => Http::response('', 200),
            'a.test/geo' => Http::response('', 451),
            'a.test/gone' => Http::response('', 404),
            'a.test/down' => Http::response('', 503),
            'a.test/moved' => Http::response('', 302, ['Location' => '/ok']),
        ]);

        $this->assertSame(SourceStatus::Ok, $this->check('https://a.test/ok'));
        $this->assertSame(SourceStatus::Restricted, $this->check('https://a.test/geo'));
        $this->assertSame(SourceStatus::Broken, $this->check('https://a.test/gone'));
        $this->assertSame(SourceStatus::Error, $this->check('https://a.test/down'));
        $this->assertSame(SourceStatus::Ok, $this->check('https://a.test/moved'));

        $source = VideoSource::where('url', 'https://a.test/gone')->sole();
        $this->assertSame('HTTP 404', $source->check_message);
        $this->assertNotNull($source->last_checked_at);
        $source->update(['url' => 'https://a.test/ok']);
        $this->assertNull($source->fresh()->check_status);
    }

    public function test_internal_addresses_are_never_requested(): void
    {
        Http::fake(['a.test/*' => Http::response('', 302, ['Location' => 'https://internal.test/admin'])]);

        $this->assertSame(SourceStatus::Broken, $this->check('https://internal.test/'));
        Http::assertNothingSent();
        $this->assertSame(SourceStatus::Broken, $this->check('https://a.test/redirect'));
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'internal.test'));
    }

    public function test_youtube_is_checked_through_oembed(): void
    {
        Http::fake(['www.youtube.com/oembed*' => Http::response('', 404)]);

        $this->assertSame(SourceStatus::Broken, $this->check('https://www.youtube.com/watch?v=abc'));
    }

    public function test_command_queues_only_stale_active_sources(): void
    {
        Queue::fake();
        $this->source('https://a.test/new');
        $this->source('https://a.test/off')->update(['is_active' => false]);
        $this->source('https://a.test/fresh')->forceFill(['check_status' => 'ok', 'last_checked_at' => now()])->saveQuietly();

        $this->artisan('sources:check')->assertSuccessful();

        Queue::assertPushed(CheckVideoSource::class, 1);
    }
}
