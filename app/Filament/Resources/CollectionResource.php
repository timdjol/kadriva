<?php

namespace App\Filament\Resources {

    use App\Filament\Resources\CollectionResource\Pages\ManageCollections;
    use App\Models\Collection;
    use Filament\Actions\BulkActionGroup;
    use Filament\Actions\DeleteBulkAction;
    use Filament\Actions\EditAction;
    use Filament\Forms\Components\Select;
    use Filament\Forms\Components\Textarea;
    use Filament\Forms\Components\TextInput;
    use Filament\Forms\Components\Toggle;
    use Filament\Resources\Resource;
    use Filament\Schemas\Schema;
    use Filament\Tables\Columns\IconColumn;
    use Filament\Tables\Columns\TextColumn;
    use Filament\Tables\Table;

    class CollectionResource extends Resource
    {
        protected static ?string $model = Collection::class;

        protected static bool $hasTitleCaseModelLabel = false;

        protected static ?string $modelLabel = 'подборка';

        protected static ?string $pluralModelLabel = 'Подборки';

        protected static ?int $navigationSort = 2;

        public static function form(Schema $schema): Schema
        {
            return $schema->components([
                TextInput::make('name')->label('Название')->required(),
                TextInput::make('slug')->label('Адрес (slug)')->required()->unique(ignoreRecord: true),
                Textarea::make('description')->label('Описание'),
                Select::make('titles')->label('Фильмы и сериалы')->relationship('titles', 'name')->multiple()->searchable()->preload(),
                TextInput::make('sort_order')->label('Порядок')->integer()->minValue(0)->maxValue(65535)->default(0)->required()
                    ->helperText('Меньшее число — выше на главной.'),
                Toggle::make('is_published')->label('Опубликовано'),
            ]);
        }

        public static function table(Table $table): Table
        {
            return $table->columns([
                TextColumn::make('name')->label('Название')->searchable(),
                TextColumn::make('titles_count')->label('Карточек')->counts('titles'),
                IconColumn::make('is_published')->label('Опубликовано')->boolean(),
            ])->recordActions([EditAction::make()])
                ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
        }

        public static function getPages(): array
        {
            return ['index' => ManageCollections::route('/')];
        }
    }
}

namespace App\Filament\Resources\CollectionResource\Pages {

    use App\Filament\Resources\CollectionResource;
    use Filament\Actions\CreateAction;
    use Filament\Resources\Pages\ManageRecords;

    class ManageCollections extends ManageRecords
    {
        protected static string $resource = CollectionResource::class;

        protected function getHeaderActions(): array
        {
            return [CreateAction::make()];
        }
    }
}
