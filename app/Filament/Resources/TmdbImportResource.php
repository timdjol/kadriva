<?php

namespace App\Filament\Resources {

    use App\Filament\Resources\TmdbImportResource\Pages\ManageTmdbImports;
    use App\Models\TmdbImport;
    use App\Services\Tmdb\TmdbSync;
    use Filament\Actions\Action;
    use Filament\Resources\Resource;
    use Filament\Tables\Columns\TextColumn;
    use Filament\Tables\Filters\SelectFilter;
    use Filament\Tables\Table;

    class TmdbImportResource extends Resource
    {
        private const STATUSES = [
            TmdbImport::QUEUED => 'В очереди',
            TmdbImport::RUNNING => 'Загружается',
            TmdbImport::DONE => 'Готово',
            TmdbImport::FAILED => 'Ошибка',
        ];

        protected static ?string $model = TmdbImport::class;

        protected static ?int $navigationSort = 8;

        protected static ?string $navigationLabel = 'Импорт TMDB';

        protected static bool $hasTitleCaseModelLabel = false;

        protected static ?string $modelLabel = 'импорт';

        protected static ?string $pluralModelLabel = 'Импорт TMDB';

        public static function canViewAny(): bool
        {
            return auth()->user()?->role === 'admin';
        }

        public static function canCreate(): bool
        {
            return false;
        }

        public static function table(Table $table): Table
        {
            return $table->columns([
                TextColumn::make('tmdb_id')->label('TMDB ID')->searchable(),
                TextColumn::make('type')->label('Тип')->formatStateUsing(fn (string $state): string => $state === 'series' ? 'Сериал' : 'Фильм'),
                TextColumn::make('title.name')->label('Название')->placeholder('—'),
                TextColumn::make('status')->label('Статус')->badge()
                    ->formatStateUsing(fn (string $state): string => self::STATUSES[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        TmdbImport::DONE => 'success',
                        TmdbImport::FAILED => 'danger',
                        TmdbImport::RUNNING => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('error')->label('Ошибка')->limit(80)->tooltip(fn (TmdbImport $record): ?string => $record->error)->placeholder('—'),
                TextColumn::make('updated_at')->label('Обновлено')->dateTime('d.m.Y H:i')->sortable(),
            ])
                ->filters([SelectFilter::make('status')->label('Статус')->options(self::STATUSES)])
                ->recordActions([
                    Action::make('retry')->label('Повторить')
                        ->visible(fn (TmdbImport $record): bool => ! $record->isInProgress())
                        ->action(fn (TmdbImport $record) => app(TmdbSync::class)->queue($record->tmdb_id, $record->type, $record->publish)),
                ])
                ->defaultSort('updated_at', 'desc')
                ->poll('5s');
        }

        public static function getPages(): array
        {
            return ['index' => ManageTmdbImports::route('/')];
        }
    }
}

namespace App\Filament\Resources\TmdbImportResource\Pages {

    use App\Filament\Resources\TmdbImportResource;
    use App\Services\Tmdb\TmdbSync;
    use Filament\Actions\Action;
    use Filament\Forms\Components\TextInput;
    use Filament\Forms\Components\Toggle;
    use Filament\Notifications\Notification;
    use Filament\Resources\Pages\ManageRecords;
    use Throwable;

    class ManageTmdbImports extends ManageRecords
    {
        protected static string $resource = TmdbImportResource::class;

        protected function getHeaderActions(): array
        {
            return [
                Action::make('sync')
                    ->label('Загрузить популярное')
                    ->schema([
                        TextInput::make('pages')->label('Страниц на каждый тип (по 20 записей)')
                            ->numeric()->integer()->minValue(1)->maxValue(10)
                            ->default(config('services.tmdb.sync_pages'))->required(),
                        Toggle::make('publish')->label('Публиковать новые карточки сразу')
                            ->default(config('services.tmdb.auto_publish')),
                    ])
                    ->action(function (array $data): void {
                        try {
                            $queued = app(TmdbSync::class)->queuePopular((int) $data['pages'], (bool) $data['publish']);
                            Notification::make()->title('В очереди на импорт: '.$queued)->success()->send();
                        } catch (Throwable $exception) {
                            Notification::make()->title('Синхронизация не запущена')->body($exception->getMessage())->danger()->send();
                        }
                    }),
            ];
        }
    }
}
