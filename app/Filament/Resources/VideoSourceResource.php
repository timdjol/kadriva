<?php

namespace App\Filament\Resources {

    use App\Domain\Video\LocalVideos;
    use App\Domain\Video\SourceChecker;
    use App\Domain\Video\SourceStatus;
    use App\Domain\Video\VideoMode;
    use App\Filament\Resources\VideoSourceResource\Pages\ManageVideoSources;
    use App\Jobs\CheckVideoSource;
    use App\Models\Episode;
    use App\Models\VideoSource;
    use Closure;
    use Filament\Actions\Action;
    use Filament\Actions\BulkAction;
    use Filament\Actions\BulkActionGroup;
    use Filament\Actions\DeleteBulkAction;
    use Filament\Actions\EditAction;
    use Filament\Forms\Components\Checkbox;
    use Filament\Forms\Components\Select;
    use Filament\Forms\Components\TextInput;
    use Filament\Forms\Components\Toggle;
    use Filament\Notifications\Notification;
    use Filament\Resources\Resource;
    use Filament\Schemas\Components\Utilities\Get;
    use Filament\Schemas\Components\Utilities\Set;
    use Filament\Schemas\Schema;
    use Filament\Tables\Columns\IconColumn;
    use Filament\Tables\Columns\TextColumn;
    use Filament\Tables\Filters\SelectFilter;
    use Filament\Tables\Table;
    use Illuminate\Database\Eloquent\Builder;
    use Illuminate\Database\Eloquent\Collection;
    use Illuminate\Database\Eloquent\Model;

    class VideoSourceResource extends Resource
    {
        protected static ?string $model = VideoSource::class;

        protected static ?int $navigationSort = 6;

        protected static bool $hasTitleCaseModelLabel = false;

        protected static ?string $modelLabel = 'источник';

        protected static ?string $pluralModelLabel = 'Источники видео';

        public static function canEdit(Model $record): bool
        {
            return self::isAdmin() || ! $record->mode->adminOnly();
        }

        public static function form(Schema $schema): Schema
        {
            $isFile = fn (Get $get): bool => self::mode($get('mode')) === VideoMode::File;
            $needsPermission = fn (Get $get): bool => self::mode($get('mode'))?->requiresPermission() ?? false;

            return $schema->components([
                Select::make('title_id')->label('Фильм или сериал')->relationship('title', 'name')
                    ->searchable()->preload()->required()->live()
                    ->afterStateUpdated(fn (Set $set) => $set('episode_id', null)),
                Select::make('episode_id')->label('Серия')
                    ->relationship('episode', 'name', fn (Builder $query, Get $get) => $query->with('season')
                        ->whereHas('season', fn (Builder $season) => $season->where('title_id', $get('title_id'))))
                    ->getOptionLabelFromRecordUsing(fn (Episode $record): string => "S{$record->season->number}E{$record->number} · {$record->name}")
                    ->searchable()->preload()
                    ->helperText('Источник показывается только у выбранной серии. Трейлер без серии виден у всех серий.'),
                Select::make('provider_id')->label('Провайдер')->relationship('provider', 'name')->preload()->required(),
                Select::make('mode')->label('Тип')->options(self::modeOptions())->live()->required()
                    ->helperText(self::isAdmin() ? null : 'Файлы, встроенное и прямое воспроизведение добавляет администратор.'),
                Select::make('file')->label('Файл')->columnSpanFull()->searchable()
                    ->options(fn (): array => collect(app(LocalVideos::class)->names())->mapWithKeys(fn (string $name) => [$name => $name])->all())
                    ->visible($isFile)->required($isFile)
                    ->helperText('MP4 или WebM из папки '.config('video.files_path').'. Добавляйте только видео, которые вправе смотреть и хранить. Файлы видны лишь после входа и только на личном сайте.'),
                TextInput::make('url')->label('Ссылка')->url()->startsWith('https://')->required()->columnSpanFull()
                    ->hidden($isFile)
                    ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        if (self::mode($get('mode')) === VideoMode::Embed
                            && ! in_array(parse_url((string) $value, PHP_URL_HOST), config('video.embed_hosts'), true)) {
                            $fail('Домен не разрешён для встраивания: добавьте его в VIDEO_EMBED_HOSTS.');
                        }
                    }),
                Select::make('countries')->label('Страны')->options(config('cinema.countries'))->multiple()
                    ->helperText('Пусто — доступен во всех странах.'),
                TextInput::make('priority')->label('Приоритет')->integer()->minValue(0)->maxValue(65535)->default(100)->required()
                    ->helperText('Меньшее число показывается раньше среди источников одного типа.'),
                Select::make('audio_languages')->label('Языки озвучки')->options(config('cinema.languages'))->multiple(),
                Select::make('subtitle_languages')->label('Языки субтитров')->options(config('cinema.languages'))->multiple(),
                TextInput::make('legal_basis')->label('Правовое основание')->maxLength(255)->columnSpanFull()
                    ->placeholder('Например: договор № 12 от 01.12.2026')
                    ->required($needsPermission),
                Checkbox::make('legal_confirmed')
                    ->label('Подтверждаю право на встраивание или прямое воспроизведение')
                    ->dehydrated(false)->columnSpanFull()
                    ->visible($needsPermission)
                    ->accepted($needsPermission),
                Toggle::make('is_active')->label('Активен')->default(true),
            ]);
        }

        public static function table(Table $table): Table
        {
            return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['title', 'provider', 'episode.season', 'legalConfirmer']))
                ->columns([
                    TextColumn::make('title.name')->label('Название')->searchable()
                        ->description(fn (VideoSource $record): ?string => $record->episode
                            ? "S{$record->episode->season->number}E{$record->episode->number}" : null),
                    TextColumn::make('provider.name')->label('Провайдер'),
                    TextColumn::make('mode')->label('Тип')->badge()
                        ->formatStateUsing(fn (VideoMode $state): string => $state->label()),
                    TextColumn::make('countries')->label('Страны')->placeholder('Все'),
                    TextColumn::make('check_status')->label('Проверка')->badge()->placeholder('Не проверялась')
                        ->tooltip(fn (VideoSource $record): ?string => $record->check_status
                            ? $record->check_message.', '.$record->last_checked_at?->format('d.m.Y H:i') : null),
                    IconColumn::make('is_active')->label('Активен')->boolean(),
                    TextColumn::make('legalConfirmer.name')->label('Права подтвердил')->placeholder('—')
                        ->toggleable(isToggledHiddenByDefault: true),
                    TextColumn::make('priority')->label('Приоритет')->sortable()->toggleable(isToggledHiddenByDefault: true),
                ])
                ->filters([
                    SelectFilter::make('check_status')->label('Проверка')->options(SourceStatus::class),
                    SelectFilter::make('mode')->label('Тип')
                        ->options(collect(VideoMode::sources())->mapWithKeys(fn (VideoMode $mode) => [$mode->value => $mode->label()])),
                ])
                ->recordActions([
                    Action::make('check')->label('Проверить')
                        ->action(function (VideoSource $record): void {
                            $status = app(SourceChecker::class)->check($record);
                            Notification::make()->title($status->getLabel())->body($record->check_message)->color($status->getColor())->send();
                        }),
                    EditAction::make()
                        ->mutateRecordDataUsing(fn (array $data): array => [...$data, 'file' => self::mode($data['mode']) === VideoMode::File ? $data['url'] : null])
                        ->mutateDataUsing(self::withConfirmation(...)),
                ])
                ->checkIfRecordIsSelectableUsing(fn (VideoSource $record): bool => self::canEdit($record))
                ->toolbarActions([BulkActionGroup::make([
                    BulkAction::make('checkSelected')->label('Проверить ссылки')
                        ->action(function (Collection $records): void {
                            $records->each(fn (VideoSource $record) => CheckVideoSource::dispatch($record));
                            Notification::make()->title('В очереди на проверку: '.$records->count())->success()->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ])]);
        }

        /**
         * Records who confirmed the rights. The form cannot be submitted without the confirmation checkbox.
         */
        public static function withConfirmation(array $data): array
        {
            $needed = self::mode($data['mode'])?->requiresPermission() ?? false;
            if (self::mode($data['mode']) === VideoMode::File) {
                $data['url'] = $data['file'];
            }
            unset($data['file']);

            return [
                ...$data,
                'legal_confirmed_by' => $needed ? auth()->id() : null,
                'legal_confirmed_at' => $needed ? now() : null,
            ];
        }

        public static function getPages(): array
        {
            return ['index' => ManageVideoSources::route('/')];
        }

        private static function modeOptions(): array
        {
            return collect(VideoMode::sources())
                ->filter(fn (VideoMode $mode) => self::isAdmin() || ! $mode->adminOnly())
                ->mapWithKeys(fn (VideoMode $mode) => [$mode->value => $mode->label()])
                ->all();
        }

        private static function mode(VideoMode|string|null $state): ?VideoMode
        {
            return $state instanceof VideoMode ? $state : VideoMode::tryFrom((string) $state);
        }

        private static function isAdmin(): bool
        {
            return auth()->user()?->role === 'admin';
        }
    }
}

namespace App\Filament\Resources\VideoSourceResource\Pages {

    use App\Filament\Resources\VideoSourceResource;
    use Filament\Actions\CreateAction;
    use Filament\Resources\Pages\ManageRecords;

    class ManageVideoSources extends ManageRecords
    {
        protected static string $resource = VideoSourceResource::class;

        protected function getHeaderActions(): array
        {
            return [CreateAction::make()->mutateDataUsing(VideoSourceResource::withConfirmation(...))];
        }
    }
}
