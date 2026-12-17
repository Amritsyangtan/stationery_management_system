<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CustomerGroupResource\Pages;
use App\Filament\Support\UI;
use App\Models\CustomerGroup;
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

class CustomerGroupResource extends Resource
{
    protected static ?string $model = CustomerGroup::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-user-group';

    protected static ?string $navigationLabel = 'ग्राहक समूह';

    protected static string|\UnitEnum|null $navigationGroup = 'ग्राहक / Supplier';

    protected static ?string $modelLabel = 'ग्राहक समूह';

    protected static ?string $pluralModelLabel = 'ग्राहक समूह';

    protected static ?int $navigationSort = 40;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('उधारो खाताको नियम')->columns(2)->schema([
                TextInput::make('name')->label('नाम (English)')->required()->maxLength(100),
                TextInput::make('name_np')->label('नेपाली नाम')->maxLength(100),
                TextInput::make('code')->label('Code')->required()->maxLength(30)->unique(ignoreRecord: true)->disabled(fn (?CustomerGroup $record) => (bool) $record?->is_system)->dehydrated(),
                Toggle::make('allow_credit')->label('उधारो दिने')->default(true),
                TextInput::make('default_credit_limit')->label('Default उधारो सीमा (रु.)')->numeric()->minValue(0)->default(0)->helperText('० = सीमा छैन'),
                Select::make('default_price_tier')->label('Default मूल्य')->options(['retail' => 'खुद्रा (Retail)', 'wholesale' => 'थोक (Wholesale)'])->default('retail')->required(),
                TextInput::make('credit_days')->label('भुक्तानी अवधि (दिन)')->numeric()->minValue(0)->default(30),
                Toggle::make('is_active')->label('सक्रिय')->default(true),
            ])->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name_np')->label('समूह')->description(fn ($record) => $record->name),
                IconColumn::make('allow_credit')->label('उधारो')->boolean(),
                UI::money('default_credit_limit', 'उधारो सीमा'),
                TextColumn::make('default_price_tier')->label('मूल्य')->badge()->formatStateUsing(fn ($state) => $state === 'wholesale' ? 'थोक' : 'खुद्रा'),
                TextColumn::make('customers_count')->label('ग्राहक')->counts('customers'),
                TextColumn::make('customers_sum_current_balance')->label('कुल बाँकी')->sum('customers', 'current_balance')->alignEnd(),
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
            'index' => Pages\ManageCustomerGroupRecords::route('/'),
        ];
    }
}
