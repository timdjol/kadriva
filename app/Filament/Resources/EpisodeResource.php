<?php

namespace App\Filament\Resources {

    use App\Filament\Resources\EpisodeResource\Pages\ManageEpisodes;
    use App\Models\Episode;
    use App\Models\Season;
    use Filament\Actions\CreateAction;
    use Filament\Actions\DeleteAction;
    use Filament\Actions\EditAction;
    use Filament\Forms\Components\DatePicker;
    use Filament\Forms\Components\Select;
    use Filament\Forms\Components\Textarea;
    use Filament\Forms\Components\TextInput;
    use Filament\Resources\Resource;
    use Filament\Schemas\Schema;
    use Filament\Tables\Columns\TextColumn;
    use Filament\Tables\Table;
    use Illuminate\Database\Eloquent\Builder;

    class EpisodeResource extends Resource
    {
        protected static ?string $model = Episode::class;

        protected static bool $hasTitleCaseModelLabel = false;

        protected static ?string $modelLabel = 'серия';

        protected static ?string $pluralModelLabel = 'Серии';

        protected static ?int $navigationSort = 5;

        public static function form(Schema $schema): Schema
        {
            return $schema->components([
                Select::make('season_id')->label('Сезон')
                    ->relationship('season', 'name', fn (Builder $query) => $query->with('title'))
                    ->getOptionLabelFromRecordUsing(fn (Season $record): string => "{$record->title->name} · сезон {$record->number}")
                    ->getSearchResultsUsing(fn (string $search): array => Season::with('title')
                        ->whereHas('title', fn (Builder $query) => $query->where('name', 'like', "%{$search}%"))
                        ->orderBy('title_id')->orderBy('number')->limit(50)->get()
                        ->mapWithKeys(fn (Season $season) => [$season->id => "{$season->title->name} · сезон {$season->number}"])->all())
                    ->searchable()->preload()->required(),
                TextInput::make('number')->label('Номер')->numeric()->minValue(1)->required(),
                TextInput::make('name')->label('Название')->required(),
                Textarea::make('description')->label('Описание')->columnSpanFull(),
                TextInput::make('runtime_minutes')->label('Длительность, мин')->numeric()->minValue(1),
                TextInput::make('still_url')->label('Кадр')->url(),
                DatePicker::make('air_date')->label('Дата выхода'),
            ]);
        }

        public static function table(Table $table): Table
        {
            return $table->columns([
                TextColumn::make('season.title.name')->label('Тайтл')->searchable(),
                TextColumn::make('season.number')->label('Сезон'),
                TextColumn::make('number')->label('Серия')->sortable(),
                TextColumn::make('name')->label('Название')->searchable(),
            ])->headerActions([CreateAction::make()])
                ->recordActions([EditAction::make(), DeleteAction::make()]);
        }

        public static function getPages(): array
        {
            return ['index' => ManageEpisodes::route('/')];
        }
    }
}

namespace App\Filament\Resources\EpisodeResource\Pages {

    use App\Filament\Resources\EpisodeResource;
    use Filament\Resources\Pages\ManageRecords;

    class ManageEpisodes extends ManageRecords
    {
        protected static string $resource = EpisodeResource::class;
    }
}
