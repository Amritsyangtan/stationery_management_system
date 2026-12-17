# Stationery Shop Management System — Installation (नेपालीमा)

> Laravel 13 · Filament 5 · Livewire 4 · MySQL 8 · Spatie Permission · mPDF · PHP **8.4**

तपाईंको project मा Laravel र सबै code छ। अब बाँकी: **४ package install + database setup**।
यसका लागि `setup.bat` (Windows) वा `setup.sh` (Linux/Mac) तयार छ।

---

## छिटो तरिका (सल्लाह)

1. यो zip को सबै file आफ्नो project folder (`stationery_shop_management_system`) मा **copy गरेर overwrite** गर्नुहोस्।
   (zip मा `vendor` र `node_modules` छैनन् — तपाईंका पुराना नै रहन्छन्।)
2. MySQL मा database बनाउनुहोस्:
   ```sql
   CREATE DATABASE stationery_shop_management_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
3. Project folder मा `setup.bat` double-click गर्नुहोस् (वा CMD मा `setup.bat`)।
   Script ले क्रमैसँग गर्छ:

| Step | काम |
|---|---|
| 1 | `composer require filament/filament:"^5.0" spatie/laravel-permission mpdf/mpdf picqer/php-barcode-generator -W` |
| 2 | `.env` बनाउने (पहिले छैन भने) — यहाँ रोकिन्छ, DB नाम/password मिलाएर Enter |
| 3 | **Business test** (SQLite memory मा — तपाईंको database छुँदैन)। Fail भए setup रोकिन्छ |
| 4 | `php artisan filament:assets` |
| 5 | `php artisan migrate` |
| 6 | `php artisan db:seed` + `storage:link` |
| 7 | `php artisan app:create-super-admin` |

4. `php artisan serve` → `http://localhost:8000/admin`

> **Spatie migration publish नगर्नुहोस्** (`vendor:publish --provider=...Permission...`)। त्यसको migration
> `database/migrations/2026_12_14_000000_create_permission_tables.php` मा पहिले नै छ।
> **`filament:install --panels` पनि नचलाउनुहोस्** — Panel provider तयार छ र `bootstrap/providers.php` मा register गरिसकिएको छ।

---

## चाहिने कुरा

| कुरा | Version |
|---|---|
| PHP | **8.4** (तपाईंको vendor मा Symfony 8 छ, त्यसैले 8.4 अनिवार्य) |
| PHP extensions | `bcmath, intl, gd, zip, mbstring, pdo_mysql, pdo_sqlite, fileinfo` |
| MySQL / MariaDB | MySQL 8.0+ / MariaDB 10.6+ |
| Composer | 2.x |

`php -v` र `php -m` ले जाँच्नुहोस्। XAMPP/Laragon मा extension नभए `php.ini` मा `;extension=bcmath` को `;` हटाउनुहोस्।
`pdo_sqlite` test का लागि चाहिन्छ।

---

## Composer मा version मिलेन भने

`filament/filament:"^5.0"` मा error आए:

```bash
composer require filament/filament spatie/laravel-permission mpdf/mpdf picqer/php-barcode-generator -W
```

(version नतोकी — Composer ले Laravel 13 सँग मिल्ने नयाँ version छान्छ।) कुन version आयो `composer show filament/filament` ले हेरेर Claude लाई बताउनुहोस्।

---

## Scheduler (alert, backup, मिलान)

Windows Task Scheduler बाट हरेक मिनेट: `php artisan schedule:run` (project folder बाट)।
Linux cron: `* * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1`

| Command | समय | काम |
|---|---|---|
| `shop:reconcile` | 01:00 | Stock र ग्राहक खाता ledger सँग मिल्छ कि जाँच |
| `shop:backup` | 02:00 | MySQL backup (`storage/app/backups`) — XAMPP मा `.env` मा `MYSQLDUMP_PATH` |
| `shop:alerts` | 08:00 | कम/सकिएको stock, उधारो सीमा, स्वीकृत गर्न बाँकी |
| `shop:daily-summary` | 20:30 | दिनको बिक्री सारांश |

---

## पहिलो पटक login पछि

1. **सेटिङ → पसल सेटिङ**: नाम, ठेगाना, PAN/VAT, Logo, Invoice prefix, VAT on/off
2. **सेटिङ → आर्थिक वर्ष**: ०८३/०८४ चालु छ कि हेर्ने
3. **सामान**: Unit र खुद्रा/थोक मूल्यसहित थप्ने, वा CSV import (Template download गरेर)
4. **ग्राहक**: पुराना उधारो ग्राहक Opening बाँकीसहित
5. **सेटिङ → प्रयोगकर्ता**: Staff र Role

## Printer

- **80mm**: driver मा paper 80mm; Chrome print मा *Margins: None*, *Headers and footers: off*। Dialog बिना print: Chrome shortcut मा `--kiosk-printing`
- **58mm**: पसल सेटिङ → Thermal चौडाइ = 58mm
- **A4**: सामान्य printer; PDF download पनि छ

## समस्या आएमा

| समस्या | समाधान |
|---|---|
| `Call to undefined function bcadd()` | `bcmath` extension खोल्नुहोस् |
| `Class "Filament\PanelProvider" not found` | Step 1 (composer require) सफल भएन — फेरि चलाउनुहोस् |
| `Table 'permissions' already exists` | Spatie migration दुई पटक publish भयो — `database/migrations` मा `create_permission_tables` नाम भएको **अर्को** file हटाउनुहोस् |
| Login पछि 403 | `php artisan app:create-super-admin` फेरि; user सक्रिय छ कि हेर्नुहोस् |
| Logo/फोटो देखिँदैन | `php artisan storage:link` |
| Permission परिवर्तन लागू भएन | `php artisan permission:cache-reset` |
| अरू जुनसुकै error | पूरा message Claude लाई पठाउनुहोस् |
