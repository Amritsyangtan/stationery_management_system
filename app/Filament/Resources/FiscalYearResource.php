<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FiscalYearResource\Pages;
use App\Filament\Support\UI;
use App\Models\FiscalYear;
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

class FiscalYearResource extends Resource
{
    protected static ?string $model = FiscalYear::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-calendar';

    protected static ?string $navigationLabel = 'आर्थिक वर्ष';

    protected static string|\UnitEnum|null $navigationGroup = 'सेटिङ';

    protected static ?string $modelLabel = 'आर्थिक वर्ष';

    protected static ?string $pluralModelLabel = 'आर्थिक वर्ष';

    protected static ?int $navigationSort = 92;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('नाम')->required()->maxLength(20)->unique(ignoreRecord: true)->helperText('जस्तै: 083/084'),
            DatePicker::make('start_date')->label('सुरु मिति (AD)')->required()->native(true),
            DatePicker::make('end_date')->label('अन्तिम मिति (AD)')->required()->native(true)->after('start_date'),
            Toggle::make('is_active')->label('चालु आर्थिक वर्ष')->helperText('एउटा मात्र चालु हुन्छ'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('आ.व.'),
                UI::bsDate('start_date', 'सुरु'),
                UI::bsDate('end_date', 'अन्त्य'),
                IconColumn::make('is_active')->label('चालु')->boolean(),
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
            'index' => Pages\ManageFiscalYearRecords::route('/'),
        ];
    }
}
