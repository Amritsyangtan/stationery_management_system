<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RoleResource\Pages;
use App\Models\User;
use App\Support\Permissions;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleResource extends Resource
{
    protected static ?string $model = Role::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-shield-check';

    protected static ?string $navigationLabel = 'Role / अनुमति';

    protected static string|\UnitEnum|null $navigationGroup = 'सेटिङ';

    protected static ?string $modelLabel = 'Role';

    protected static ?string $pluralModelLabel = 'Role र Permission';

    protected static ?int $navigationSort = 91;

    public static function form(Schema $schema): Schema
    {
        $labels = Permissions::all();

        return $schema->components([
            TextInput::make('name')->label('Role नाम')->required()->maxLength(50)->unique(ignoreRecord: true)
                ->disabled(fn (?Role $record) => $record?->name === User::SUPER_ADMIN),
            TextInput::make('guard_name')->default('web')->hidden()->dehydrated(),
            CheckboxList::make('permissions')->label('Permissions')
                ->relationship('permissions', 'name')
                ->getOptionLabelFromRecordUsing(fn (Permission $p) => $labels[$p->name] ?? $p->name)
                ->columns(3)->searchable()->bulkToggleable()->columnSpanFull()
                ->disabled(fn (?Role $record) => $record?->name === User::SUPER_ADMIN)
                ->helperText('Super Admin सधैं सबै permission पाउँछ।'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Role')->searchable(),
                TextColumn::make('permissions_count')->label('Permission संख्या')->counts('permissions'),
                TextColumn::make('users_count')->label('प्रयोगकर्ता')->counts('users'),
            ])
            ->recordActions([EditAction::make()->modalWidth('7xl')]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageRoles::route('/')];
    }
}
