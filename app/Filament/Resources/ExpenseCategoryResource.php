<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ExpenseCategoryResource\Pages;
use App\Filament\Support\UI;
use App\Models\ExpenseCategory;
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

class ExpenseCategoryResource extends Resource
{
    protected static ?string $model = ExpenseCategory::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-folder';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-folder';

    protected static ?string $navigationLabel = 'खर्च शीर्षक';

    protected static string|\UnitEnum|null $navigationGroup = 'हिसाब';

    protected static ?string $modelLabel = 'खर्च शीर्षक';

    protected static ?string $pluralModelLabel = 'खर्च शीर्षक';

    protected static ?int $navigationSort = 61;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('नाम')->required()->maxLength(100)->unique(ignoreRecord: true),
            TextInput::make('name_np')->label('नेपाली नाम')->maxLength(100),
            Toggle::make('is_active')->label('सक्रिय')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name_np')->label('शीर्षक')->description(fn ($record) => $record->name)->searchable(['name', 'name_np']),
                TextColumn::make('expenses_count')->label('Entry')->counts('expenses'),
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
            'index' => Pages\ManageExpenseCategoryRecords::route('/'),
        ];
    }
}
