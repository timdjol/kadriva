<?php

namespace App\Console\Commands;

use App\Services\Tmdb\TmdbSync;
use Illuminate\Console\Command;
use Throwable;

class SyncTmdb extends Command
{
    protected $signature = 'tmdb:sync
        {--type= : movie или series, по умолчанию оба}
        {--pages= : страниц популярного на тип, по 20 записей}
        {--publish : сразу публиковать новые карточки}';

    protected $description = 'Поставить в очередь импорт популярного из TMDB';

    public function handle(TmdbSync $sync): int
    {
        $type = $this->option('type');
        $pages = (int) ($this->option('pages') ?? config('services.tmdb.sync_pages'));
        if (($type && ! in_array($type, ['movie', 'series'], true)) || $pages < 1 || $pages > 50) {
            $this->error('--type: movie или series; --pages: от 1 до 50.');

            return self::INVALID;
        }

        try {
            $queued = $sync->queuePopular(
                $pages,
                $this->option('publish') || config('services.tmdb.auto_publish'),
                $type ? [$type] : ['movie', 'series'],
            );
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("В очереди на импорт: {$queued}");

        return self::SUCCESS;
    }
}
