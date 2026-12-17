<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ExpenseResource\Pages;
use App\Filament\Support\UI;
use App\Models\Account;
use App\Models\Expense;
use App\Services\ExpenseService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ExpenseResource extends Resource
{
    protected static ?string $model = Expense::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-receipt-refund';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-receipt-refund';

    protected static ?string $navigationLabel = 'खर्च';

    protected static string|\UnitEnum|null $navigationGroup = 'हिसाब';

    protected static ?string $modelLabel = 'खर्च';

    protected static ?string $pluralModelLabel = 'खर्च (Expenses)';

    protected static ?int $navigationSort = 60;

    public static function getNavigationBadge(): ?string
    {
        $n = Expense::query()->where('status', 'pending')->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'स्वीकृत गर्न बाँकी';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            UI::datePicker('expense_date', 'खर्च मिति')->required()->maxDate(now()),
            Select::make('expense_category_id')->label('शीर्षक')->relationship('category', 'name_np', fn ($query) => $query->where('is_active', true))->required()->preload(),
            TextInput::make('amount')->label('रकम')->numeric()->required()->minValue(0.01),
            Select::make('method')->label('भुक्तानी माध्यम')->options(UI::methods())->default('cash')->required(),
            TextInput::make('description')->label('विवरण')->maxLength(255)->columnSpanFull(),
            FileUpload::make('receipt_path')->label('Bill / Receipt (फोटो वा PDF)')->disk('local')->directory('expense-receipts')
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])->maxSize(4096)
                ->downloadable()->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['category', 'creator']))
            ->defaultSort('expense_date', 'desc')
            ->columns([
                TextColumn::make('expense_no')->label('नं')->searchable(),
                UI::bsDate('expense_date'),
                TextColumn::make('category.name_np')->label('शीर्षक'),
                TextColumn::make('description')->label('विवरण')->limit(35)->searchable(),
                TextColumn::make('method')->label('माध्यम')->badge(),
                UI::money('amount', 'रकम'),
                TextColumn::make('creator.name')->label('Entry')->toggleable(),
                TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn ($state) => UI::statusLabel($state))->color(fn ($state) => UI::statusColor($state)),
            ])
            ->filters([
                SelectFilter::make('status')->options(['pending' => 'बाँकी', 'approved' => 'स्वीकृत', 'rejected' => 'अस्वीकृत', 'cancelled' => 'Cancel']),
                SelectFilter::make('expense_category_id')->label('शीर्षक')->relationship('category', 'name_np'),
                Filter::make('this_month')->label('यो महिना')->query(fn (Builder $query) => $query->whereMonth('expense_date', now()->month)->whereYear('expense_date', now()->year)),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('approve')->label('स्वीकृत')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (Expense $e) => $e->status === 'pending' && UI::can('expense.approve'))
                    ->requiresConfirmation()
                    ->action(fn (Expense $e) => UI::run(fn () => app(ExpenseService::class)->approve($e, auth()->user()), 'खर्च स्वीकृत')),
                Action::make('reject')->label('अस्वीकृत')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (Expense $e) => $e->status === 'pending' && UI::can('expense.approve'))
                    ->schema([TextInput::make('reason')->label('कारण')->required()])
                    ->action(fn (Expense $e, array $data) => UI::run(fn () => app(ExpenseService::class)->reject($e, $data['reason'], auth()->user()), 'अस्वीकृत')),
                Action::make('cancel')->label('Cancel')->icon('heroicon-o-arrow-uturn-left')->color('danger')
                    ->visible(fn (Expense $e) => $e->status === 'approved' && UI::can('expense.approve'))
                    ->schema([TextInput::make('reason')->label('कारण')->required()])->requiresConfirmation()
                    ->action(fn (Expense $e, array $data) => UI::run(fn () => app(ExpenseService::class)->cancel($e, $data['reason'], auth()->user()), 'खर्च Cancel — हिसाब उल्टियो')),
                Action::make('receipt')->label('Receipt')->icon('heroicon-o-paper-clip')->color('gray')
                    ->visible(fn (Expense $e) => (bool) $e->receipt_path)
                    ->action(fn (Expense $e) => \Illuminate\Support\Facades\Storage::disk('local')->download($e->receipt_path)),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageExpenses::route('/')];
    }
}
