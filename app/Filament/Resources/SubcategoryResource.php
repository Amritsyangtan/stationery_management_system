<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SubcategoryResource\Pages;
use App\Filament\Support\UI;
use App\Models\Subcategory;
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

class SubcategoryResource extends Resource
{
    protected static ?string $model = Subcategory::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-squares-2x2';

    protected static ?string $navigationLabel = 'Subcategory';

    protected static string|\UnitEnum|null $navigationGroup = 'सामान र Stock';

    protected static ?string $modelLabel = 'Subcategory';

    protected static ?string $pluralModelLabel = 'Subcategories';

    protected static ?int $navigationSort = 21;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('category_id')->label('Category')->relationship('category', 'name')->searchable()->preload()->required(),
            TextInput::make('name')->label('नाम')->required()->maxLength(100),
            TextInput::make('name_np')->label('नेपाली नाम')->maxLength(100),
            Toggle::make('is_active')->label('सक्रिय')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('category.name')->label('Category')->sortable(),
                TextColumn::make('name')->label('नाम')->searchable(),
                TextColumn::make('name_np')->label('नेपाली नाम'),
                IconColumn::make('is_active')->label('सक्रिय')->boolean(),
            ])
            ->filters([
                SelectFilter::make('category_id')->label('Category')->relationship('category', 'name'),
            ])
            ->recordActions([
                
                EditAction::make(),
                DeleteAction::make()->label('हटाउने'),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageSubcategoryRecords::route('/'),
        ];
    }
}
