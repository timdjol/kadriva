<?php

namespace App\Filament\Resources {

    use App\Filament\Resources\AuditLogResource\Pages\ManageAuditLogs;
    use App\Models\AuditLog;
    use Filament\Actions\ViewAction;
    use Filament\Infolists\Components\KeyValueEntry;
    use Filament\Infolists\Components\TextEntry;
    use Filament\Resources\Resource;
    use Filament\Schemas\Schema;
    use Filament\Tables\Columns\TextColumn;
    use Filament\Tables\Filters\SelectFilter;
    use Filament\Tables\Table;
    use Illuminate\Database\Eloquent\Model;

    class AuditLogResource extends Resource
    {
        private const ACTIONS = ['created' => 'Создание', 'updated' => 'Изменение', 'deleted' => 'Удаление'];

        private const ENTITIES = [
            'App\Models\Title' => 'Карточка', 'App\Models\Genre' => 'Жанр', 'App\Models\Season' => 'Сезон',
            'App\Models\Episode' => 'Серия', 'App\Models\Collection' => 'Подборка', 'App\Models\Provider' => 'Провайдер',
            'App\Models\VideoSource' => 'Источник', 'App\Models\User' => 'Пользователь', 'App\Models\TmdbImport' => 'Импорт TMDB',
        ];

        protected static ?string $model = AuditLog::class;

        protected static bool $hasTitleCaseModelLabel = false;

        protected static ?string $modelLabel = 'запись';

        protected static ?string $pluralModelLabel = 'Журнал изменений';

        protected static ?int $navigationSort = 100;

        public static function canViewAny(): bool
        {
            return auth()->user()?->role === 'admin';
        }

        public static function canCreate(): bool
        {
            return false;
        }

        public static function canEdit(Model $record): bool
        {
            return false;
        }

        public static function canDelete(Model $record): bool
        {
            return false;
        }

        public static function infolist(Schema $schema): Schema
        {
            return $schema->components([
                TextEntry::make('user.name')->label('Кто')->placeholder('Удалённый пользователь'),
                TextEntry::make('ip_address')->label('IP')->placeholder('—'),
                KeyValueEntry::make('before')->label('Было')->keyLabel('Поле')->valueLabel('Значение')
                    ->state(fn (AuditLog $record): array => $record->changes()['old'])
                    ->visible(fn (AuditLog $record): bool => $record->changes()['old'] !== []),
                KeyValueEntry::make('after')->label('Стало')->keyLabel('Поле')->valueLabel('Значение')
                    ->state(fn (AuditLog $record): array => $record->changes()['new'])
                    ->visible(fn (AuditLog $record): bool => $record->changes()['new'] !== []),
            ]);
        }

        public static function table(Table $table): Table
        {
            return $table->modifyQueryUsing(fn ($query) => $query->with('user'))
                ->columns([
                    TextColumn::make('created_at')->label('Когда')->dateTime('d.m.Y H:i:s')->sortable(),
                    TextColumn::make('user.name')->label('Кто')->searchable()->placeholder('Удалённый пользователь'),
                    TextColumn::make('action')->label('Действие')->badge()
                        ->formatStateUsing(fn (string $state): string => self::ACTIONS[$state] ?? $state)
                        ->color(fn (string $state): string => ['created' => 'success', 'deleted' => 'danger'][$state] ?? 'gray'),
                    TextColumn::make('auditable_type')->label('Объект')
                        ->formatStateUsing(fn (string $state, AuditLog $record): string => (self::ENTITIES[$state] ?? class_basename($state)).' #'.$record->auditable_id),
                ])
                ->filters([
                    SelectFilter::make('action')->label('Действие')->options(self::ACTIONS),
                    SelectFilter::make('auditable_type')->label('Объект')->options(self::ENTITIES),
                ])
                ->recordActions([ViewAction::make()->modalHeading('Подробности')])
                ->defaultSort('id', 'desc');
        }

        public static function getPages(): array
        {
            return ['index' => ManageAuditLogs::route('/')];
        }
    }
}

namespace App\Filament\Resources\AuditLogResource\Pages {

    use App\Filament\Resources\AuditLogResource;
    use Filament\Resources\Pages\ManageRecords;

    class ManageAuditLogs extends ManageRecords
    {
        protected static string $resource = AuditLogResource::class;
    }
}
