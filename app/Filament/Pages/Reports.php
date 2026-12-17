<?php

namespace App\Filament\Pages;

use App\Exceptions\BusinessException;
use App\Filament\Support\UI;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Reports\ReportExporter;
use App\Services\Reports\ReportService;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Livewire\Attributes\Computed;

class Reports extends Page
{
    protected string $view = 'filament.pages.reports';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-chart-bar';

    protected static string|\UnitEnum|null $navigationGroup = 'Report';

    protected static ?string $navigationLabel = 'सबै Report';

    protected static ?string $title = 'Report';

    protected Width|string|null $maxContentWidth = Width::Full;

    public ?array $filters = [];

    public static function canAccess(): bool
    {
        return ReportService::available(auth()->user()) !== [];
    }

    public function mount(): void
    {
        $available = ReportService::available(auth()->user());
        $q = request()->query();
        $this->form->fill([
            'report' => isset($q['report']) && isset($available[$q['report']]) ? $q['report'] : array_key_first($available),
            'from' => $q['from'] ?? now()->startOfMonth()->toDateString(),
            'to' => $q['to'] ?? now()->toDateString(),
            'customer_id' => $q['customer_id'] ?? null,
            'supplier_id' => $q['supplier_id'] ?? null,
            'product_id' => $q['product_id'] ?? null,
            'school_id' => $q['school_id'] ?? null,
            'group_id' => $q['group_id'] ?? null,
            'category_id' => $q['category_id'] ?? null,
            'user_id' => $q['user_id'] ?? null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $needs = fn (array $reports) => fn (Get $get) => in_array($get('report'), $reports, true);

        return $schema->statePath('filters')->columns(['default' => 1, 'sm' => 2, 'xl' => 4])->components([
            Select::make('report')->label('Report')->options(ReportService::available(auth()->user()))->required()->live()->searchable()->columnSpan(['default' => 1, 'sm' => 2]),
            DatePicker::make('from')->label('देखि')->native(true)->live()
                ->helperText(fn ($state) => $state ? 'वि.सं. ' . \App\Support\NepaliDate::format($state) : null),
            DatePicker::make('to')->label('सम्म')->native(true)->live()
                ->helperText(fn ($state) => $state ? 'वि.सं. ' . \App\Support\NepaliDate::format($state) : null),
            Select::make('customer_id')->label('ग्राहक')->searchable()->live()
                ->visible($needs(['customer_ledger', 'payment_collection']))
                ->getSearchResultsUsing(fn (string $search) => Customer::query()->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%")->limit(30)->pluck('name', 'id'))
                ->getOptionLabelUsing(fn ($value) => Customer::withTrashed()->find($value)?->name),
            Select::make('supplier_id')->label('Supplier')->searchable()->live()
                ->visible($needs(['supplier_ledger', 'purchase']))
                ->options(fn () => Supplier::query()->orderBy('name')->pluck('name', 'id')),
            Select::make('product_id')->label('सामान')->searchable()->live()
                ->visible($needs(['stock_movement']))
                ->getSearchResultsUsing(fn (string $search) => Product::query()->where('name', 'like', "%{$search}%")->orWhere('code', $search)->limit(30)->pluck('name', 'id'))
                ->getOptionLabelUsing(fn ($value) => Product::withTrashed()->find($value)?->name),
            Select::make('school_id')->label('विद्यालय')->live()
                ->visible($needs(['school_student_due']))
                ->options(fn () => Customer::query()->whereHas('group', fn ($q) => $q->where('code', CustomerGroup::SCHOOL))->pluck('name', 'id')),
            Select::make('group_id')->label('ग्राहक समूह')->live()
                ->visible($needs(['customer_due', 'ageing']))
                ->options(fn () => CustomerGroup::query()->pluck('name_np', 'id')),
            Select::make('category_id')->label('Category')->live()
                ->visible($needs(['stock', 'stock_valuation', 'product_sales', 'category_sales']))
                ->options(fn () => Category::query()->orderBy('name')->pluck('name', 'id')),
            Select::make('user_id')->label('प्रयोगकर्ता')->live()
                ->visible(fn (Get $get) => in_array($get('report'), ['daily_sales', 'product_sales'], true) && UI::can('report.sales'))
                ->options(fn () => User::query()->pluck('name', 'id')),
        ]);
    }

    #[Computed]
    public function data(): array
    {
        $f = $this->filters ?? [];
        if (empty($f['report'])) {
            return ['error' => 'Report छान्नुहोस्।'];
        }
        try {
            return app(ReportService::class)->run($f['report'], $f, auth()->user());
        } catch (BusinessException $e) {
            return ['error' => $e->getMessage()];
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return ['error' => 'छानिएको record भेटिएन।'];
        }
    }

    private function exportName(): string
    {
        return ($this->filters['report'] ?? 'report') . '-' . now()->format('Ymd-His');
    }

    public function exportCsv()
    {
        $d = $this->data;

        return isset($d['error']) ? null : app(ReportExporter::class)->csv($d, $this->exportName());
    }

    public function exportXlsx()
    {
        $d = $this->data;

        return isset($d['error']) ? null : app(ReportExporter::class)->xlsx($d, $this->exportName());
    }

    public function exportPdf()
    {
        $d = $this->data;
        if (isset($d['error'])) {
            return null;
        }
        $pdf = app(ReportExporter::class)->pdf($d, $this->exportName());

        return response()->streamDownload(fn () => print($pdf->getContent()), $this->exportName() . '.pdf', ['Content-Type' => 'application/pdf']);
    }
}
