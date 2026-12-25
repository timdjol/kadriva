<?php

namespace App\Console\Commands;

use App\Jobs\CheckVideoSource;
use App\Models\VideoSource;
use Illuminate\Console\Command;

class CheckVideoSources extends Command
{
    protected $signature = 'sources:check {--days=7 : проверять источники, которые не проверялись столько дней}';

    protected $description = 'Поставить в очередь проверку ссылок на видео';

    public function handle(): int
    {
        $sources = VideoSource::query()->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('check_status')
                ->orWhereNull('last_checked_at')
                ->orWhere('last_checked_at', '<', now()->subDays((int) $this->option('days'))));

        $count = 0;
        $sources->eachById(function (VideoSource $source) use (&$count): void {
            CheckVideoSource::dispatch($source);
            $count++;
        });
        $this->info("В очереди на проверку: {$count}");

        return self::SUCCESS;
    }
}
