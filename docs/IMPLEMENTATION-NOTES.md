# Implementation Notes — Phase 2 देखि 10 (२०८३ मंसिर २८ / 2026-12-14)

## ⚠️ स्थिति: Code पूरा, तर अझै चलाएर जाँचिएको छैन

यो code Claude को workspace मा लेखिएको हो। त्यहाँ Packagist block भएकाले Laravel/Filament install गर्न सकिएन।
**जाँच भएको:** सबै १९० PHP file को syntax (`php -l`), सबै `App\…` class भएको, report/service method मिलेको, Blade directive सन्तुलित।
**जाँच नभएको:** Migration चलाउने, Filament screen खुल्ने, test चलाउने।

त्यसैले पहिलो पटक चलाउँदा केही error आउन सक्छ — विशेषगरी Filament 5 को API (तल हेर्नुहोस्)।
Error आए पूरा message पठाउनुहोस्, मिलाइदिन्छु। **`php artisan test` सबै pass नभई production मा नचलाउनुहोस्।**

### पहिले जाँच्ने क्रम
1. `php artisan migrate:fresh --seed` — Migration र Seeder
2. `php artisan test --filter=StationeryWorkflowTest` — १२ वटा business test (stock, उधारो, नाफा, हिसाब मिलान)
3. `/admin` login → हरेक menu एक पटक खोल्ने
4. POS मा एउटा नगद, एउटा उधारो, एउटा थोक बिक्री → 80mm र A4 print
5. Report → नाफा/नोक्सान, Cash Book, ग्राहक बाँकी

### Filament 5 का बारेमा मानिएका कुरा (error आए यहीँ हेर्ने)
Filament 5 = Filament 4 को API + Livewire 4। त्यसैले Filament 4 को ढाँचा प्रयोग गरिएको छ:
- Form: `Filament\Schemas\Schema`, layout `Filament\Schemas\Components\Section`, `Get/Set` → `Filament\Schemas\Components\Utilities\*`
- Actions: `Filament\Actions\*`, table मा `->recordActions()` / `->toolbarActions()`, modal form `->schema([...])`
- Page: `protected string $view` (non-static), `$maxContentWidth` मा `Filament\Support\Enums\Width`
- Navigation: `string|\BackedEnum|null $navigationIcon`, `string|\UnitEnum|null $navigationGroup`

## अपडेट — २०८३ मंसिर २८ (Project upload पछि)

तपाईंको upload गरिएको project जाँच गरियो: मैले दिएका सबै file थिए, कुनै फरक थिएन। बाँकी भेटिएका र गरिएका काम:

| बाँकी थियो | गरियो |
|---|---|
| Filament, Spatie, mPDF, Barcode package install भएका थिएनन् | `setup.bat` / `setup.sh` ले install गर्छ (यो workspace मा Packagist block) |
| `AdminPanelProvider` register थिएन | `bootstrap/providers.php` मा थपियो |
| Spatie को migration थिएन | `2026_12_14_000000_create_permission_tables.php` थपियो (publish गर्नु पर्दैन) |
| Timezone UTC थियो | `Asia/Kathmandu` (`APP_TIMEZONE`) |
| `.env.example` मा नाम/locale | `Stationery Shop`, `np`, timezone |
| Default `ExampleTest` (`/` = 200) ले fail गर्थ्यो | Redirect र guest print जाँच्ने test |
| `docs/` folder थिएन | थपियो |

### Code review मा भेटिएका bug (मिलाइयो)
- **Filament closure parameter नाम** (ठूलो): ७३ लाइनमा `fn ($s)`, `fn ($v)`, `fn ($q)` थिए। Filament ले नाम (`$state`, `$record`, `$value`, `$search`, `$query`) हेरेर मान दिन्छ — नमिल्दा screen खोल्दा "unresolvable" error आउँथ्यो। सबै मिलाइयो; model type भएका `$record`।
- Customer असुली / Supplier भुक्तानी modal को default → `fillForm()`।
- Audit log view: nested array ले `KeyValueEntry` मा error दिन सक्थ्यो → JSON text।
- `ImageColumn::size()` (Filament 4/5 मा नाम फेरिएको) हटाइयो।
- `SaleCalculator`: line discount rounding (`+` को सट्टा `array_merge`)।

### यहाँ चलाएर जाँचिएको (PHP 8.3, framework बिना)
- `Money` (rounding, नेपाली comma format), `NepaliNumber::inWords`, `NepaliDate` — १८/१८ pass, ७००० दिन BS⇄AD round-trip मिल्यो, आज = २०८३-०८-२८।
- `SaleCalculator` — VAT, bill discount बाँडफाँड (पूरै बाँडियो), lines को जोड = grand total, गलत discount रोकियो।

### अझै तपाईंको computer मा जाँच्नुपर्ने
तपाईंको `vendor` ले PHP 8.4 माग्छ, यो workspace मा 8.3 मात्र छ र PHP 8.4 build गर्ने अनुमति मिलेन। त्यसैले
**Laravel boot, migration, Filament screen र `StationeryWorkflowTest` (१२ test) अझै चलाइएको छैन।** `setup.bat` को Step 3 ले यही चलाउँछ।

## Phase अनुसार के बन्यो

| Phase | काम | मुख्य file |
|---|---|---|
| 1 | Migration (९ file, ~४० table), Model (३८) | `database/migrations`, `app/Models` |
| 2 | Auth, ५ Role, ~१२० Permission, Policy, Audit log, Login log, `app:create-super-admin` | `app/Support/Permissions.php`, `app/Policies`, `Models/Concerns/Auditable.php` |
| 3 | Settings, Category, Brand, Unit, Product (unit + खुद्रा/थोक मूल्य), Barcode (EAN-13), CSV import/export, Label print | `ProductResource`, `ProductService`, `ShopSettings` |
| 4 | ग्राहक समूह + ग्राहक (विद्यार्थी/शिक्षक/विद्यालय), Supplier, Purchase (Draft→Confirm→Cancel), landed cost | `CustomerResource`, `PurchaseService` |
| 5 | Stock ledger (append-only), WAC, Adjustment (maker-checker), Opening stock/बाँकी, Reconcile | `StockService`, `StockAdjustmentService`, `OpeningBalanceService` |
| 6 | POS (scanner, F-keys, hold/resume, split payment, उधारो सीमा, idempotency), A4 + 80mm + PDF | `Pages/Pos.php`, `SaleService`, `SaleCalculator`, `InvoiceRenderer`, `views/print/*` |
| 7 | Sales return (restock/बिग्रिएको, refund वा खातामा जम्मा), Purchase return | `SalesReturnService`, `PurchaseReturnService` |
| 8 | असुली (FIFO allocation), Supplier भुक्तानी, उल्टाउने, खर्च (स्वीकृति + receipt) | `PaymentService`, `ExpenseService` |
| 9 | Double-entry journal, ३० Report (PDF/Excel/CSV), BS महिना/आ.व. | `LedgerService`, `ReportService`, `Pages/Reports.php` |
| 10 | Dashboard (६ widget), Notification (घण्टी), Scheduler, Backup, Test | `Filament/Widgets`, `Console/Commands`, `tests/Feature` |

## ४ विशेष सुविधा — कहाँ छ

| सुविधा | Code |
|---|---|
| उधारो खाता (समूहअनुसार) | `customer_groups`, `CustomerResource`, `SaleService` (credit नियम), `PaymentService`, Report: `group_due`, `school_student_due`, `ageing`, `customer_ledger`, A4 Statement |
| Wholesale/Retail | `product_units.retail_price/wholesale_price/min_selling_price/wholesale_min_qty`, `PriceResolver`, Report: `retail_wholesale` |
| Unit Conversion | `product_units.conversion_factor`, `UnitConverter` (toBase, breakdown), stock सधैं base unit मा |
| A4 + 80mm | `InvoiceRenderer` (एउटै data), `print/a4.blade.php`, `print/thermal.blade.php`, mPDF PDF |

## सरल बनाइएका / बाँकी कुरा
- **Exchange**: छुट्टै screen छैन — Return गर्दा "खातामा जम्मा" छानेर सोही ग्राहकलाई नयाँ बिल (बाँकी आफैं मिल्छ)। Walk-in लाई Refund + नयाँ बिल।
- **Import**: CSV मात्र (Excel बाट "CSV UTF-8" मा save)। `.xlsx` सिधै import छैन।
- **PDF font**: mPDF को `freeserif`। Mukta TTF थप्न बाँकी (INSTALLATION §१०)।
- **Thermal**: Browser print। ESC/POS सिधा print छैन (निर्णय D6)।
- **IRD/CBMS**: छैन (निर्णय D9)।
- **BS मिति**: 2070–2090 data; 2083 को महिना pharmacy doc को मितिसँग मिलाइएको। पात्रोसँग जाँच्नुहोस्।
