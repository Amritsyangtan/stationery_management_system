<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UnitResource\Pages;
use App\Filament\Support\UI;
use App\Models\Unit;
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

class UnitResource extends Resource
{
    protected static ?string $model = Unit::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-scale';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-scale';

    protected static ?string $navigationLabel = 'Unit';

    protected static string|\UnitEnum|null $navigationGroup = 'सामान र Stock';

    protected static ?string $modelLabel = 'Unit';

    protected static ?string $pluralModelLabel = 'Units';

    protected static ?int $navigationSort = 23;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('नाम (English)')->required()->maxLength(50)->unique(ignoreRecord: true),
            TextInput::make('name_np')->label('नेपाली नाम')->maxLength(50),
            TextInput::make('short_name')->label('छोटो नाम')->required()->maxLength(20)->unique(ignoreRecord: true)->helperText('जस्तै: pcs, pkt, box, doz'),
            Toggle::make('allows_decimal')->label('दशमलव मात्रा मिल्ने (Kg, Meter)')->helperText('Piece, Packet जस्तामा बन्द राख्नुहोस्'),
            Toggle::make('is_active')->label('सक्रिय')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('नाम')->searchable(),
                TextColumn::make('name_np')->label('नेपाली'),
                TextColumn::make('short_name')->label('छोटो'),
                IconColumn::make('allows_decimal')->label('दशमलव')->boolean(),
                IconColumn::make('is_active')->label('सक्रिय')->boolean(),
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
            'index' => Pages\ManageUnitRecords::route('/'),
        ];
    }
}
