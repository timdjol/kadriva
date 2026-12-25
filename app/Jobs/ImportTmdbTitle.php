<?php

namespace App\Jobs;

use App\Models\TmdbImport;
use App\Services\Tmdb\TmdbImporter;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Str;
use Throwable;

class ImportTmdbTitle implements ShouldQueue
{
    use Queueable;

    public const RETRY_HOURS = 6;

    // Waiting for the rate limiter also counts as an attempt, so the job is limited by time and real errors instead.
    public int $maxExceptions = 3;

    // Long series need one or two requests per season. Must stay below retry_after in config/queue.php.
    public int $timeout = 300;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public TmdbImport $import) {}

    public function middleware(): array
    {
        return [new RateLimited('tmdb')];
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addHours(self::RETRY_HOURS);
    }

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(TmdbImporter $importer): void
    {
        $this->import->update(['status' => TmdbImport::RUNNING]);

        try {
            $title = $importer->import($this->import->tmdb_id, $this->import->type, $this->import->publish);
        } catch (Throwable $exception) {
            if ($exception instanceof RequestException && $exception->response->clientError() && $exception->response->status() !== 429) {
                // A removed title or a rejected key will not fix itself on retry.
                $this->fail($exception);

                return;
            }
            $this->import->update(['status' => TmdbImport::QUEUED, 'error' => $this->message($exception)]);

            throw $exception;
        }

        $this->import->update([
            'status' => TmdbImport::DONE, 'title_id' => $title->id, 'error' => null, 'finished_at' => now(),
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        $this->import->update([
            'status' => TmdbImport::FAILED, 'error' => $this->message($exception), 'finished_at' => now(),
        ]);
    }

    private function message(?Throwable $exception): string
    {
        return Str::limit($exception?->getMessage() ?: 'Неизвестная ошибка', 1000);
    }
}
