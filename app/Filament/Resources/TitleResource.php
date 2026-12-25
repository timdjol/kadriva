<?php

namespace App\Filament\Resources {

    use App\Filament\Resources\TitleResource\Pages\ManageTitles;
    use App\Models\Title;
    use Filament\Actions\BulkAction;
    use Filament\Actions\BulkActionGroup;
    use Filament\Actions\DeleteBulkAction;
    use Filament\Actions\EditAction;
    use Filament\Forms\Components\DatePicker;
    use Filament\Forms\Components\Select;
    use Filament\Forms\Components\Textarea;
    use Filament\Forms\Components\TextInput;
    use Filament\Forms\Components\Toggle;
    use Filament\Resources\Resource;
    use Filament\Schemas\Components\Utilities\Get;
    use Filament\Schemas\Components\Utilities\Set;
    use Filament\Schemas\Schema;
    use Filament\Tables\Columns\IconColumn;
    use Filament\Tables\Columns\TextColumn;
    use Filament\Tables\Filters\TernaryFilter;
    use Filament\Tables\Table;
    use Illuminate\Database\Eloquent\Collection;
    use Illuminate\Support\Str;
    use Illuminate\Validation\Rules\Unique;

    class TitleResource extends Resource
    {
        // The Content-Security-Policy only allows images from this host and from the site itself.
        private const IMAGES = 'https://image.tmdb.org/';

        protected static ?string $model = Title::class;

        protected static bool $hasTitleCaseModelLabel = false;

        protected static ?string $modelLabel = 'карточка';

        protected static ?string $pluralModelLabel = 'Карточки';

        protected static ?int $navigationSort = 1;

        /** @return array<int, string> */
        private static function imageHosts(): array
        {
            return [self::IMAGES, rtrim((string) config('app.url'), '/').'/'];
        }

        public static function form(Schema $schema): Schema
        {
            return $schema->components([
                TextInput::make('name')->label('Название')->required()->maxLength(255)->live(onBlur: true)
                    ->afterStateUpdated(fn (string $operation, ?string $state, Set $set) => $operation === 'create' ? $set('slug', Str::slug((string) $state)) : null),
                TextInput::make('original_name')->label('Оригинальное название')->maxLength(255),
                TextInput::make('slug')->label('Адрес (slug)')->required()->alphaDash()->maxLength(255)->unique(ignoreRecord: true),
                Select::make('type')->label('Тип')->options(['movie' => 'Фильм', 'series' => 'Сериал'])->required()->live(),
                Textarea::make('description')->label('Описание')->rows(4)->columnSpanFull(),
                Select::make('genres')->label('Жанры')->relationship('genres', 'name')->multiple()->preload(),
                TextInput::make('runtime_minutes')->label('Длительность, мин')->integer()->minValue(1)->maxValue(1000),
                DatePicker::make('release_date')->label('Дата выхода')->live(onBlur: true)
                    ->afterStateUpdated(fn (?string $state, Set $set) => $state ? $set('release_year', (int) substr($state, 0, 4)) : null),
                TextInput::make('release_year')->label('Год')->integer()->minValue(1888)->maxValue(2100),
                TextInput::make('country_code')->label('Страна производства')->length(2)->regex('/^[A-Z]{2}$/')->placeholder('KG'),
                TextInput::make('age_rating')->label('Возрастной рейтинг')->maxLength(20)->placeholder('12+'),
                TextInput::make('poster_url')->label('Постер')->url()->startsWith(self::imageHosts())->maxLength(255)
                    ->helperText('Изображения TMDB или этого сайта: '.implode(', ', self::imageHosts())),
                TextInput::make('backdrop_url')->label('Фон')->url()->startsWith(self::imageHosts())->maxLength(255),
                TextInput::make('rating')->label('Рейтинг')->numeric()->minValue(0)->maxValue(10)->default(0)->required(),
                TextInput::make('popularity')->label('Популярность')->integer()->minValue(0)->default(0)->required(),
                TextInput::make('tmdb_id')->label('TMDB ID')->integer()->minValue(1)
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('type', $get('type'))),
                Toggle::make('is_published')->label('Опубликовано'),
            ]);
        }

        public static function table(Table $table): Table
        {
            return $table->columns([
                TextColumn::make('name')->label('Название')->searchable()->sortable(),
                TextColumn::make('type')->label('Тип')->formatStateUsing(fn (string $state): string => $state === 'series' ? 'Сериал' : 'Фильм'),
                TextColumn::make('release_year')->label('Год')->sortable(),
                TextColumn::make('rating')->label('Рейтинг')->sortable(),
                IconColumn::make('is_published')->label('Опубликовано')->boolean(),
            ])->filters([TernaryFilter::make('is_published')->label('Опубликовано')])
                ->recordActions([EditAction::make()])
                ->toolbarActions([BulkActionGroup::make([
                    BulkAction::make('publish')->label('Опубликовать')
                        ->action(fn (Collection $records) => $records->each->update(['is_published' => true]))
                        ->deselectRecordsAfterCompletion(),
                    DeleteBulkAction::make(),
                ])]);
        }

        public static function getPages(): array
        {
            return ['index' => ManageTitles::route('/')];
        }
    }
}

namespace App\Filament\Resources\TitleResource\Pages {

    use App\Filament\Resources\TitleResource;
    use App\Services\Tmdb\TmdbImporter;
    use Filament\Actions\Action;
    use Filament\Actions\CreateAction;
    use Filament\Forms\Components\Select;
    use Filament\Forms\Components\TextInput;
    use Filament\Forms\Components\Toggle;
    use Filament\Notifications\Notification;
    use Filament\Resources\Pages\ManageRecords;
    use Throwable;

    class ManageTitles extends ManageRecords
    {
        protected static string $resource = TitleResource::class;

        protected function getHeaderActions(): array
        {
            return [
                CreateAction::make(),
                Action::make('importTmdb')
                    ->label('Импорт TMDB')
                    ->form([
                        Select::make('type')->label('Тип')->options(['movie' => 'Фильм', 'series' => 'Сериал'])->required(),
                        TextInput::make('tmdb_id')->numeric()->required()->label('TMDB ID'),
                        Toggle::make('publish')->label('Опубликовать сразу'),
                    ])
                    ->action(function (array $data): void {
                        try {
                            $title = app(TmdbImporter::class)->import((int) $data['tmdb_id'], $data['type'], (bool) ($data['publish'] ?? false));
                            Notification::make()->title('Импортировано: '.$title->name)->success()->send();
                        } catch (Throwable $exception) {
                            Notification::make()->title('Импорт не выполнен')->body($exception->getMessage())->danger()->send();
                        }
                    }),
            ];
        }
    }
}
