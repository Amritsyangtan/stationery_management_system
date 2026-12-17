<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Filament\Support\UI;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-users';

    protected static ?string $navigationLabel = 'प्रयोगकर्ता';

    protected static string|\UnitEnum|null $navigationGroup = 'सेटिङ';

    protected static ?string $modelLabel = 'प्रयोगकर्ता';

    protected static ?string $pluralModelLabel = 'प्रयोगकर्ता';

    protected static ?int $navigationSort = 90;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('नाम')->required()->maxLength(100),
            TextInput::make('email')->label('Email (Login)')->email()->required()->unique(ignoreRecord: true),
            TextInput::make('phone')->label('फोन')->tel()->maxLength(20),
            TextInput::make('password')->label('Password')->password()->revealable()
                ->rule(Password::min(8))
                ->required(fn (string $operation) => $operation === 'create')
                ->dehydrated(fn ($state) => filled($state))
                ->dehydrateStateUsing(fn ($state) => Hash::make($state))
                ->helperText(fn (string $operation) => $operation === 'edit' ? 'बदल्नु छैन भने खाली छोड्नुहोस्' : 'कम्तीमा ८ अक्षर'),
            Select::make('roles')->label('Role')->relationship('roles', 'name')->multiple()->preload()->required()
                ->disabled(fn () => ! UI::can('role.update')),
            Toggle::make('is_active')->label('सक्रिय (Login गर्न मिल्ने)')->default(true)
                ->disabled(fn (?User $record) => $record?->id === auth()->id()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('नाम')->searchable()->sortable(),
                TextColumn::make('email')->label('Email')->searchable(),
                TextColumn::make('phone')->label('फोन'),
                TextColumn::make('roles.name')->label('Role')->badge(),
                IconColumn::make('is_active')->label('सक्रिय')->boolean(),
                TextColumn::make('last_login_at')->label('अन्तिम Login')->since()->sortable(),
            ])
            ->filters([TernaryFilter::make('is_active')->label('सक्रिय')])
            ->recordActions([
                EditAction::make(),
                Action::make('toggle')
                    ->label(fn (User $r) => $r->is_active ? 'निष्क्रिय' : 'सक्रिय')
                    ->icon(fn (User $r) => $r->is_active ? 'heroicon-o-no-symbol' : 'heroicon-o-check-circle')
                    ->color(fn (User $r) => $r->is_active ? 'danger' : 'success')
                    ->requiresConfirmation()
                    ->visible(fn (User $r) => $r->id !== auth()->id() && UI::can('user.update'))
                    ->action(fn (User $r) => $r->update(['is_active' => ! $r->is_active])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageUsers::route('/')];
    }
}
