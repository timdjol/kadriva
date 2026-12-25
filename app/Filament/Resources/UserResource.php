<?php

namespace App\Filament\Resources {

    use App\Filament\Resources\UserResource\Pages\ManageUsers;
    use App\Models\User;
    use Filament\Actions\BulkActionGroup;
    use Filament\Actions\DeleteBulkAction;
    use Filament\Actions\EditAction;
    use Filament\Forms\Components\Select;
    use Filament\Forms\Components\TextInput;
    use Filament\Resources\Resource;
    use Filament\Schemas\Schema;
    use Filament\Tables\Columns\IconColumn;
    use Filament\Tables\Columns\TextColumn;
    use Filament\Tables\Table;
    use Illuminate\Support\Facades\Hash;

    class UserResource extends Resource
    {
        protected static ?string $model = User::class;

        protected static bool $hasTitleCaseModelLabel = false;

        protected static ?string $modelLabel = 'пользователь';

        protected static ?string $pluralModelLabel = 'Пользователи';

        protected static ?int $navigationSort = 9;

        public static function canViewAny(): bool
        {
            return auth()->user()?->role === 'admin';
        }

        public static function form(Schema $schema): Schema
        {
            return $schema->components([
                TextInput::make('name')->label('Имя')->required(),
                TextInput::make('email')->label('Email')->email()->required()->unique(ignoreRecord: true),
                TextInput::make('password')->label('Пароль')->password()->revealable()
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrateStateUsing(fn (string $state): string => Hash::make($state))
                    ->dehydrated(fn (?string $state): bool => filled($state)),
                Select::make('role')->label('Роль')->options(['admin' => 'Администратор', 'editor' => 'Редактор', 'user' => 'Пользователь'])->required(),
                Select::make('country_code')->label('Страна')->options(config('cinema.countries'))->required(),
            ]);
        }

        public static function table(Table $table): Table
        {
            return $table->columns([
                TextColumn::make('name')->label('Имя')->searchable(),
                TextColumn::make('email')->label('Email')->searchable(),
                IconColumn::make('email_verified_at')->label('Email подтверждён')->boolean()
                    ->state(fn (User $record): bool => $record->hasVerifiedEmail()),
                TextColumn::make('role')->label('Роль')->badge(),
                TextColumn::make('country_code')->label('Страна'),
            ])->recordActions([EditAction::make()])
                ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
        }

        public static function getPages(): array
        {
            return ['index' => ManageUsers::route('/')];
        }
    }
}

namespace App\Filament\Resources\UserResource\Pages {

    use App\Filament\Resources\UserResource;
    use Filament\Actions\CreateAction;
    use Filament\Resources\Pages\ManageRecords;

    class ManageUsers extends ManageRecords
    {
        protected static string $resource = UserResource::class;

        protected function getHeaderActions(): array
        {
            return [CreateAction::make()];
        }
    }
}
