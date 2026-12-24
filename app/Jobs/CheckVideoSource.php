<?php

namespace App\Jobs;

use App\Domain\Video\SourceChecker;
use App\Models\VideoSource;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;

class CheckVideoSource implements ShouldQueue
{
    use Queueable;

    public int $maxExceptions = 1;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public VideoSource $source) {}

    public function middleware(): array
    {
        return [new RateLimited('source-check')];
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(6);
    }

    public function handle(SourceChecker $checker): void
    {
        $checker->check($this->source);
    }
}
