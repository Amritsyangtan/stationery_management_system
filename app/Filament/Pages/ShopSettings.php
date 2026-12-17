<?php

namespace App\Filament\Pages;

use App\Filament\Support\UI;
use App\Models\Setting;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ShopSettings extends Page
{
    protected string $view = 'filament.pages.shop-settings';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static string|\BackedEnum|null $activeNavigationIcon = 'heroicon-s-cog-6-tooth';

    protected static string|\UnitEnum|null $navigationGroup = 'सेटिङ';

    protected static ?string $navigationLabel = 'पसल सेटिङ';

    protected static ?string $title = 'पसल सेटिङ';

    protected static ?int $navigationSort = 89;

    public ?array $data = [];

    public const KEYS = [
        'shop_name', 'shop_name_np', 'shop_logo', 'shop_address', 'shop_phone', 'shop_email', 'pan_number', 'vat_number',
        'registration_number', 'invoice_prefix', 'invoice_start_number', 'vat_enabled', 'vat_rate', 'currency',
        'default_print_format', 'thermal_width', 'show_logo_thermal', 'nepali_digits_in_print', 'invoice_footer', 'terms_conditions',
        'backup_keep_days',
    ];

    public static function canAccess(): bool
    {
        return UI::can('setting.manage');
    }

    public function mount(): void
    {
        $all = Setting::allValues();
        $this->form->fill(array_intersect_key($all, array_flip(self::KEYS)));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('पसलको विवरण')->columns(3)->schema([
                TextInput::make('shop_name')->label('पसलको नाम (English)')->required()->maxLength(150),
                TextInput::make('shop_name_np')->label('पसलको नाम (नेपाली)')->maxLength(150),
                FileUpload::make('shop_logo')->label('Logo')->image()->disk('public')->directory('logo')->maxSize(1024),
                TextInput::make('shop_address')->label('ठेगाना')->maxLength(255),
                TextInput::make('shop_phone')->label('फोन')->maxLength(50),
                TextInput::make('shop_email')->label('Email')->email(),
                TextInput::make('pan_number')->label('PAN नं.')->maxLength(20),
                TextInput::make('vat_number')->label('VAT नं.')->maxLength(20),
                TextInput::make('registration_number')->label('दर्ता नं.')->maxLength(50),
            ]),
            Section::make('Invoice र VAT')->columns(3)->schema([
                TextInput::make('invoice_prefix')->label('Invoice Prefix')->default('INV')->required()->maxLength(10)->alphaDash()
                    ->helperText('नम्बर: INV-083/084-0001। नयाँ आ.व. वा पहिलो बिक्री अघि मात्र बदल्नुहोस्।'),
                TextInput::make('invoice_start_number')->label('सुरु नम्बर')->numeric()->minValue(1)->default(1)
                    ->helperText('आ.व. को पहिलो बिल बन्दा मात्र लागू हुन्छ'),
                TextInput::make('currency')->label('मुद्रा')->default('NPR')->maxLength(5),
                Toggle::make('vat_enabled')->label('पसल VAT दर्ता भएको (VAT लगाउने)')->inline(false),
                TextInput::make('vat_rate')->label('VAT दर (%)')->numeric()->default(13)->minValue(0)->maxValue(100),
                Select::make('default_print_format')->label('Default Print')->options(['thermal' => '80mm Thermal', 'a4' => 'A4'])->default('thermal'),
                Select::make('thermal_width')->label('Thermal चौडाइ')->options(['80' => '80mm', '58' => '58mm'])->default('80'),
                Toggle::make('show_logo_thermal')->label('Thermal मा Logo देखाउने')->inline(false),
                Toggle::make('nepali_digits_in_print')->label('Print मा नेपाली अंक')->default(true)->inline(false),
                TextInput::make('invoice_footer')->label('Invoice Footer सन्देश')->default('धन्यवाद! फेरि पाल्नुहोला।')->columnSpan(3),
                Textarea::make('terms_conditions')->label('नियम र सर्त (A4 मा)')->rows(3)->columnSpan(3),
            ]),
            Section::make('Backup')->columns(3)->collapsed()->schema([
                TextInput::make('backup_keep_days')->label('Backup कति दिन राख्ने')->numeric()->default(30)->minValue(3),
            ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        foreach (self::KEYS as $k) {
            if (array_key_exists($k, $data)) {
                Setting::set($k, $data[$k], 'shop');
            }
        }
        \App\Models\AuditLog::query()->create(['user_id' => auth()->id(), 'event' => 'settings_updated', 'new_values' => $data, 'ip' => request()->ip()]);
        Notification::make()->title('सेटिङ Save भयो')->success()->send();
    }
}
