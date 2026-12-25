<?php

namespace App\Filament\Widgets;

use App\Domain\Video\SourceStatus;
use App\Models\Title;
use App\Models\TmdbImport;
use App\Models\VideoSource;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

class SystemOverview extends StatsOverviewWidget
{
    protected static bool $isLazy = false;

    protected ?string $pollingInterval = '30s';

    public static function canView(): bool
    {
        return auth()->user()?->role === 'admin';
    }

    protected function getStats(): array
    {
        $failedJobs = DB::table(config('queue.failed.table'))->count();
        $failedImports = TmdbImport::where('status', TmdbImport::FAILED)->count();
        $broken = VideoSource::where('is_active', true)->where('check_status', SourceStatus::Broken)->count();

        return [
            Stat::make('Опубликовано', Title::published()->count())
                ->description('Черновиков: '.Title::where('is_published', false)->count()),
            Stat::make('Задач в очереди', Queue::size())
                ->description('Упавших: '.$failedJobs)->color($failedJobs ? 'danger' : 'gray'),
            Stat::make('Ошибок импорта TMDB', $failedImports)->color($failedImports ? 'danger' : 'gray'),
            Stat::make('Нерабочих ссылок', $broken)->description('Среди активных источников')->color($broken ? 'danger' : 'gray'),
        ];
    }
}
