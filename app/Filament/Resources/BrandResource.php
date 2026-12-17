<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BrandResource\Pages;
use App\Filament\Support\UI;
use App\Models\Brand;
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

class BrandResource extends Resource
{
    protected static ?string $model = Brand::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-storefront';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-building-storefront';

    protected static ?string $navigationLabel = 'Brand';

    protected static string|\UnitEnum|null $navigationGroup = 'सामान र Stock';

    protected static ?string $modelLabel = 'Brand';

    protected static ?string $pluralModelLabel = 'Brands';

    protected static ?int $navigationSort = 22;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Brand / Manufacturer')->required()->maxLength(100)->unique(ignoreRecord: true),
            Toggle::make('is_active')->label('सक्रिय')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('नाम')->searchable()->sortable(),
                TextColumn::make('products_count')->label('सामान')->counts('products'),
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
            'index' => Pages\ManageBrandRecords::route('/'),
        ];
    }
}
