<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CategoryResource\Pages;
use App\Filament\Support\UI;
use App\Models\Category;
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

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-tag';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-tag';

    protected static ?string $navigationLabel = 'Category';

    protected static string|\UnitEnum|null $navigationGroup = 'सामान र Stock';

    protected static ?string $modelLabel = 'Category';

    protected static ?string $pluralModelLabel = 'Categories';

    protected static ?int $navigationSort = 20;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('नाम (English)')->required()->maxLength(100)->unique(ignoreRecord: true),
            TextInput::make('name_np')->label('नाम (नेपाली)')->maxLength(100),
            Toggle::make('is_active')->label('सक्रिय')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('नाम')->searchable()->sortable(),
                TextColumn::make('name_np')->label('नेपाली नाम')->searchable(),
                TextColumn::make('products_count')->label('सामान संख्या')->counts('products'),
                IconColumn::make('is_active')->label('सक्रिय')->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('सक्रिय'),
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
            'index' => Pages\ManageCategoryRecords::route('/'),
        ];
    }
}
