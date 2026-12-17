<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AccountResource\Pages;
use App\Filament\Support\UI;
use App\Models\Account;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class AccountResource extends Resource
{
    protected static ?string $model = Account::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-library';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-building-library';

    protected static ?string $navigationLabel = 'खाता सूची';

    protected static string|\UnitEnum|null $navigationGroup = 'हिसाब';

    protected static ?string $modelLabel = 'खाता';

    protected static ?string $pluralModelLabel = 'खाता (Chart of Accounts)';

    protected static ?int $navigationSort = 65;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')->label('Code')->disabled(),
            TextInput::make('name')->label('नाम')->required(),
            TextInput::make('name_np')->label('नेपाली नाम'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('Code')->sortable(),
                TextColumn::make('name_np')->label('खाता')->description(fn ($record) => $record->name),
                TextColumn::make('type')->label('प्रकार')->badge(),
                TextColumn::make('balance')->label('हालको Balance (Dr − Cr)')->alignEnd()
                    ->state(fn ($record) => \App\Support\Money::format(app(\App\Services\Accounting\LedgerService::class)->balance($record->code))),
            ])
            ->filters([

            ])
            ->recordActions([
                
                EditAction::make(),
                
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageAccountRecords::route('/'),
        ];
    }
}
