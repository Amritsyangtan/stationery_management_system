# Stationery Shop Management System — Phase 1: Architecture

**Project:** Professional Stationery Shop Management System (एउटा मात्र पसल)
**Stack:** Laravel 13 · PHP 8.3+ (8.4 सल्लाह) · Filament 5 · Livewire 4 · MySQL 8.0 (utf8mb4_unicode_ci) · Tailwind 4 · Spatie Permission 7 · mPDF
**मिति:** २०८३ मंसिर २८ (2026-12-14)
**Status:** ✅ स्वीकृत (2026-12-14) — Section 14 का सबै Default निर्णय स्वीकृत। पाँचौं सुविधा छैन। Implementation: Amrit को computer मा Claude Code बाट, Phase 2–10 क्रमैसँग।

> **थपिएका विशेष सुविधा (तपाईंको अनुरोध):**
> 1. **उधारो खाता** — विद्यार्थी, शिक्षक, विद्यालय र नियमित ग्राहकको छुट्टाछुट्टै बाँकी हिसाब → Section 5
> 2. **Wholesale / Retail Rate** — एउटै सामानको थोक र खुद्रा मूल्य → Section 6
> 3. **Unit Conversion** — कार्टुन, प्याकेट, दर्जन, पिसअनुसार स्टक → Section 7
> 4. **A4 + 80mm Billing** — दुवै प्रकारको बिल → Section 11


---

## 1. Package (जाँचेर मात्र राख्ने)

| Package | Version | काम |
|---|---|---|
| laravel/framework | ^13.0 | Core |
| filament/filament | ^5.x | Admin panel (Livewire 4 सहित) |
| spatie/laravel-permission | ^7.x | Roles / Permissions |
| mpdf/mpdf | ^8.2 | A4 PDF, नेपाली Unicode (Mukta font) |
| picqer/php-barcode-generator | ^3.x | Code128 / EAN-13 barcode र label |
| OpenSpout (Filament सँगै) | — | Excel/CSV import-export |

**थप package नराख्ने:** BS मिति (`App\Support\NepaliDate` — File Tracking / Pharmacy बाट पुनः प्रयोग), numbering, accounting, backup सबै आफ्नै code मा।
**Server extensions:** `mbstring, gd, intl, bcmath, zip, pdo_mysql`।

---

## 2. System Architecture

```
app/
├── Models/
├── Services/                         ← सबै business logic यहाँ (Filament मा होइन)
│   ├── Inventory/StockService.php         stock in/out, lockForUpdate, movement ledger, WAC
│   ├── Inventory/UnitConverter.php        unit ⇄ base unit, "२ कार्टुन ३ प्याकेट" display
│   ├── Pricing/PriceResolver.php          retail / wholesale / min price छान्ने
│   ├── Sales/SaleService.php              POS checkout, hold/resume, cancel
│   ├── Sales/SalesReturnService.php
│   ├── Purchase/PurchaseService.php       draft → confirm → cancel, landed cost
│   ├── Purchase/PurchaseReturnService.php
│   ├── Party/CreditService.php            उधारो सीमा जाँच, customer/supplier ledger
│   ├── Payment/PaymentService.php         collection, supplier payment, allocation
│   ├── Accounting/LedgerService.php       journal posting, reversal
│   ├── Numbering/DocumentNumberService    INV-083/084-0001
│   └── Printing/InvoiceRenderer.php       A4 (mPDF/HTML) + 80mm (HTML)
├── Support/NepaliDate.php, NepaliNumber.php
├── Policies/                          हरेक model को permission
├── Filament/
│   ├── Resources/                     CRUD
│   ├── Pages/Pos.php                  custom Livewire POS (keyboard + scanner)
│   ├── Pages/Reports/*                22+ reports
│   └── Widgets/                       Dashboard
└── Console/Commands/                  stock reconcile, daily summary, alerts, backup, create-super-admin
```

**सुनौलो नियम:** Filament screen ले सिधै `stock` वा `balance` परिवर्तन गर्दैन। सधैं Service → `DB::transaction()` → `lockForUpdate()` → `stock_movements` / `transaction_lines` मा record।

---

## 3. Module Breakdown

| # | Module | मुख्य काम |
|---|---|---|
| M1 | Auth, Users, Roles | Login, user activate/deactivate, Spatie roles, activity log |
| M2 | Settings | Shop info, logo, PAN/VAT, invoice prefix, VAT %, fiscal year, printer default |
| M3 | Master Data | Category, Subcategory, Brand, Unit, Expense Category, Customer Group |
| M4 | Product | Product, product units (conversion), retail/wholesale मूल्य, barcode, import/export |
| M5 | Party | Customer (समूहअनुसार उधारो), Supplier |
| M6 | Purchase | Purchase, payment, return, cancel |
| M7 | Inventory | Stock ledger, adjustment (damage/lost/count), valuation, alerts |
| M8 | POS / Sales | POS, hold/resume, split payment, credit, invoice, reprint |
| M9 | Sales Return | Return/exchange, refund, receipt |
| M10 | Payments & Expenses | Customer collection, supplier payment, expense + receipt upload |
| M11 | Accounting | Cash/Bank book, receivable/payable, P&L |
| M12 | Reports | 22 report + थपिएका उधारो/ageing report, PDF/Excel/CSV |
| M13 | Dashboard & Alerts | Cards, chart, notification, audit log |

---

## 4. Unit, Price र Stock को आधार (सबैभन्दा महत्त्वपूर्ण निर्णय)

- हरेक Product को एउटा **Base Unit** (सबैभन्दा सानो बेच्ने एकाइ) — जस्तै Piece, Sheet, Kg, Meter।
- Database मा **stock सधैं Base Unit मा**: `decimal(14,3)` (Kg/Meter का लागि दशमलव; Piece जस्तो integer unit मा दशमलव validation ले रोक्छ)।
- **पैसा:** `decimal(14,2)`, हिसाब `bcmath` ले। **Unit cost:** `decimal(14,4)` (१ पिसको लागत ०.८३३३ जस्तो हुन सक्छ)।
- **Costing:** **Moving Weighted Average Cost (WAC)** प्रति base unit (निर्णय D1)। Stationery मा batch/expiry छैन, त्यसैले WAC सबैभन्दा सही र सरल।

---

## 5. उधारो खाता (Customer Group अनुसार छुट्टै हिसाब) ★

### 5.1 संरचना
- **`customer_groups`** (seed): `विद्यार्थी`, `शिक्षक`, `विद्यालय / संस्था`, `नियमित ग्राहक`, `Walk-in`। Admin ले थप्न मिल्ने (जस्तै "कार्यालय")।
- हरेक group मा default: **उधारो दिने कि नदिने**, **Default Credit Limit**, **Default Price Tier** (retail / wholesale), **भुक्तानी अवधि (दिन)**।
- हरेक **customer** एउटा group मा। Group को default customer मा override गर्न मिल्छ।
- **विद्यार्थी:** `school_id` (कुन विद्यालय), `class`, `roll_no`, अभिभावकको नाम/फोन (वैकल्पिक)।
- **शिक्षक:** `school_id` (वैकल्पिक), पद।
- **विद्यालय:** आफ्नै खाता — PAN, सम्पर्क व्यक्ति। विद्यालयको खाता र त्यहाँका विद्यार्थीको खाता **छुट्टाछुट्टै**; एकको बाँकी अर्कोमा मिसिँदैन।
- POS मा बिल बनाउँदा "**कसको खातामा?**" — विद्यार्थी आफैं वा विद्यालय (school ले order गरेको सामान)।

### 5.2 Ledger
- **`customer_ledger_entries`** (append-only): `customer_id, entry_date, type (opening/sale/payment/return/adjustment/reversal), debit, credit, balance_after, reference (morph)`।
- Balance = Opening + Credit Sales − Collections − Returns ± Adjustments।
- `customers.current_balance` cache मात्र हो; हरेक रात ledger को जोडसँग मिलाइन्छ (reconcile)।
- **Payment Allocation:** भुक्तानी पुराना बिलमा पहिले (FIFO) लाग्छ — कुन बिल कति तिर्न बाँकी भन्ने देखिन्छ (`payment_allocations`)।

### 5.3 नियम
- POS मा credit/partial बिक्री गर्दा: (हालको बाँकी + यो बिलको बाँकी) > credit limit भए **रोकिन्छ**; `customer.credit_override` permission भएको Manager ले कारण लेखेर मात्र पार गर्न सक्छ (audit log मा)।
- Walk-in ग्राहकलाई उधारो **कहिल्यै होइन**।
- Inactive customer लाई नयाँ उधारो दिइँदैन, तर पुरानो बाँकी उठाउन मिल्छ।

### 5.4 Report / Print
- **Group-wise Due Summary** (विद्यार्थी कुल, शिक्षक कुल, विद्यालय कुल…)
- **School-wise Student Due** (एउटा विद्यालयका सबै विद्यार्थीको बाँकी)
- **Ageing Report** (०–३०, ३१–६०, ६१–९०, ९०+ दिन)
- **Customer Statement (A4)** — विद्यालयलाई पठाउन मिल्ने, BS मितिसहित

---

## 6. Wholesale / Retail Rate ★

- मूल्य **product + unit** अनुसार राखिन्छ (`product_units` मा): `retail_price`, `wholesale_price`, `min_selling_price`, `wholesale_min_qty` (वैकल्पिक)।
  उदाहरण — Doms Pencil: Piece खुद्रा रु. १०, थोक रु. ८; Box (१०) खुद्रा रु. ९५, थोक रु. ७५।
- **Price Tier** छनोट क्रम (`PriceResolver`):
  1. POS मा cashier ले बिलको tier छानेको (Retail / Wholesale) — `sale.use_wholesale` permission चाहिन्छ
  2. नत्र customer को tier (जस्तै विद्यालय = Wholesale)
  3. नत्र customer group को default
  4. नत्र Retail
- `wholesale_min_qty` तोकिएको छ र मात्रा कम छ भने retail मूल्य लाग्छ (POS मा सूचना देखिन्छ)।
- Line rate हातले बदल्न `sale.edit_price` permission चाहिन्छ; **min_selling_price भन्दा तल** जान `sale.below_min_price` permission चाहिन्छ।
- `sale_items` मा `price_tier`, `list_rate`, `rate` snapshot — पछि मूल्य बदलिए पनि पुरानो बिल नबदलिने।
- Report: **Retail vs Wholesale बिक्री** छुट्टै।

---

## 7. Unit Conversion (कार्टुन → प्याकेट → दर्जन → पिस) ★

### 7.1 Table: `product_units`
| field | अर्थ |
|---|---|
| product_id, unit_id | UNIQUE जोडी |
| conversion_factor | १ यो unit = कति base unit (decimal 14,4) |
| barcode | Unit अनुसार छुट्टै barcode (UNIQUE) — Carton scan गर्दा carton नै थपिन्छ |
| retail_price, wholesale_price, min_selling_price, wholesale_min_qty | Section 6 |
| is_base, is_default_purchase, is_default_sale | |

उदाहरण (Base = Piece): Piece = १, Dozen = १२, Packet = १०, Box = १२०, Carton = १२००।

> **किन product अनुसार?** "१ Box = १२ Piece" सबै सामानमा एउटै हुँदैन (Pen को box १०, Pencil को १२)। Global `unit_conversions` table सामान्य सुझाव (Dozen = १२) का लागि मात्र राखिन्छ; product बनाउँदा auto-fill हुन्छ।

### 7.2 काम कसरी हुन्छ
- **Purchase:** २ Carton × रु. ९,६०० → base_qty = २,४०० पिस; प्रति पिस लागत = (line net + बाँडिएको other charge) ÷ २,४००।
- **Sale:** ३ Dozen बेच्दा stock बाट ३६ पिस घट्छ। Box "फोड्नु" पर्दैन — stock पिसमै भएकाले।
- **Stock display:** `UnitConverter` ले ठूलो unit बाट तोड्छ → "२ कार्टुन, १ बक्स, ५ पिस" (साथमा कुल पिस)।
- **Validation:** base unit integer भएमा conversion पछि दशमलव आए अस्वीकार (जस्तै १ Dozen = १२ भएकोमा ०.५ Dozen = ६ ठीक, तर ०.१ Dozen = १.२ पिस अस्वीकार)।
- कारोबार भइसकेपछि `conversion_factor` बदल्न दिइँदैन (पुराना record बिग्रिन्छन्); नयाँ unit थप्न मिल्छ।

---

## 8. Database ERD र सम्बन्ध

```mermaid
erDiagram
    categories ||--o{ subcategories : has
    categories ||--o{ products : has
    subcategories ||--o{ products : has
    brands ||--o{ products : has
    units ||--o{ products : "base unit"
    products ||--o{ product_units : "units & prices"
    units ||--o{ product_units : ""
    customer_groups ||--o{ customers : groups
    customers ||--o{ customers : "school → students"
    customers ||--o{ sales : buys
    customers ||--o{ customer_ledger_entries : ledger
    customers ||--o{ customer_payments : pays
    suppliers ||--o{ purchases : supplies
    suppliers ||--o{ supplier_ledger_entries : ledger
    suppliers ||--o{ supplier_payments : paid
    purchases ||--o{ purchase_items : lines
    purchases ||--o{ purchase_returns : returns
    purchase_returns ||--o{ purchase_return_items : lines
    sales ||--o{ sale_items : lines
    sales ||--o{ sale_payments : payments
    sales ||--o{ sales_returns : returns
    sales_returns ||--o{ sales_return_items : lines
    products ||--o{ stock_movements : ledger
    stock_adjustments ||--o{ stock_adjustment_items : lines
    accounts ||--o{ transaction_lines : posts
    transactions ||--o{ transaction_lines : lines
    expense_categories ||--o{ expenses : groups
    fiscal_years ||--o{ document_sequences : numbering
    users ||--o{ sales : "created_by"
```

---

## 9. Detailed Database Schema

सबै table मा `id`, `created_at`, `updated_at`। Financial/stock table मा `created_by`, `updated_by` (users FK)। मिति AD मा।

### 9.1 System
| Table | मुख्य Columns |
|---|---|
| users | name, email (UQ), phone, password, is_active, last_login_at, soft delete |
| roles, permissions, model_has_roles, model_has_permissions, role_has_permissions | Spatie |
| settings | key (UQ), value (json), group |
| fiscal_years | name (०८३/०८४), start_date, end_date, is_active (एउटा मात्र) |
| document_sequences | doc_type, fiscal_year_id, prefix, next_number, padding — UQ(doc_type, fiscal_year_id) |
| audit_logs | user_id, event, auditable (morph), old_values json, new_values json, ip, user_agent, reason |
| notifications | Laravel database notifications |

### 9.2 Master
| Table | मुख्य Columns |
|---|---|
| categories | name, name_np, slug (UQ), is_active |
| subcategories | category_id FK, name, name_np — UQ(category_id, name) |
| brands | name (UQ), is_active |
| units | name, name_np, short_name (UQ), allows_decimal (bool) |
| unit_conversions | from_unit_id, to_unit_id, factor — सुझाव मात्र |
| customer_groups | name, name_np, allow_credit, default_credit_limit, default_price_tier enum(retail,wholesale), credit_days, is_system |
| expense_categories | name, name_np, is_active |

### 9.3 Product
| Table | मुख्य Columns |
|---|---|
| products | code (UQ, auto: PRD-00001), name, name_np, category_id, subcategory_id null, brand_id null, base_unit_id, description, image, opening_stock (base), min_stock (base), max_stock (base), current_stock decimal(14,3) (cache), avg_cost decimal(14,4), vat_applicable bool, is_active, soft delete |
| product_units | product_id, unit_id, conversion_factor, barcode (UQ null), retail_price, wholesale_price, min_selling_price, wholesale_min_qty, is_base, is_default_purchase, is_default_sale — UQ(product_id, unit_id) |

Index: `products(name)`, `products(name_np)`, `product_units(barcode)`, `products(current_stock, min_stock)`।
Spec को "Purchase/Selling/Wholesale/Min Price" base unit को `product_units` row मा बस्छन् (form मा एउटै ठाउँमा देखिन्छन्)।

### 9.4 Party
| Table | मुख्य Columns |
|---|---|
| customers | code (UQ), customer_group_id, school_id (self FK null), name, name_np, phone, email, address, pan, class, roll_no, guardian_name, guardian_phone, opening_balance, credit_limit null (null = group default), price_tier null, current_balance (cache), is_active, soft delete — Index(phone), (customer_group_id), (school_id) |
| customer_ledger_entries | customer_id, entry_date, type, debit, credit, balance_after, reference_type/id, narration |
| suppliers | code (UQ), name, contact_person, phone, address, pan_vat, opening_balance, current_balance (cache), is_active, soft delete |
| supplier_ledger_entries | माथिको जस्तै |

### 9.5 Purchase
| Table | मुख्य Columns |
|---|---|
| purchases | purchase_no (UQ), supplier_invoice_no, supplier_id, purchase_date, status enum(draft,confirmed,cancelled), subtotal, discount, taxable_amount, vat_amount, other_charges, grand_total, paid_amount, due_amount, notes, cancelled_at, cancelled_by, cancel_reason — UQ(supplier_id, supplier_invoice_no) |
| purchase_items | purchase_id, product_id, unit_id, qty, conversion_factor (snapshot), base_qty, rate, discount, vat_amount, line_total, landed_unit_cost (base) |
| supplier_payments | payment_no (UQ), supplier_id, purchase_id null, payment_date, amount, method enum(cash,bank,qr,cheque), account_id, reference, reversed_at |
| purchase_returns | return_no (UQ), purchase_id, return_date, reason, total, settlement enum(refund,adjust_due), status |
| purchase_return_items | purchase_return_id, purchase_item_id, product_id, unit_id, qty, base_qty, rate, unit_cost, amount |

### 9.6 Sales
| Table | मुख्य Columns |
|---|---|
| sales | invoice_no (UQ), idempotency_key (UQ), sale_date, customer_id null (walk-in), bill_to enum(customer,school), price_tier, status enum(held,completed,cancelled), subtotal, item_discount, bill_discount, taxable_amount, vat_amount, grand_total, paid_amount, due_amount, change_amount, total_cost, print_count, created_by |
| sale_items | sale_id, product_id, unit_id, qty, conversion_factor, base_qty, price_tier, list_rate, rate, discount, vat_amount, line_total, unit_cost (WAC snapshot), cost_total |
| sale_payments | sale_id, method enum(cash,bank,qr,credit), account_id, amount, reference |
| held_bills | user_id, label, cart json, customer_id — 24 घण्टापछि auto-clean |
| sales_returns | return_no (UQ), sale_id, return_date, reason, refund_amount, refund_method, settlement enum(refund,reduce_due,exchange), exchange_sale_id null |
| sales_return_items | sales_return_id, sale_item_id, product_id, unit_id, qty, base_qty, rate, unit_cost (मूल बिक्रीकै), amount, restock bool |
| customer_payments | receipt_no (UQ), customer_id, payment_date, amount, method, account_id, reference, reversed_at |
| payment_allocations | payment (morph), invoice (morph), amount |

### 9.7 Inventory
| Table | मुख्य Columns |
|---|---|
| stock_movements | product_id, movement_date, type enum(opening,purchase,purchase_cancel,purchase_return,sale,sale_cancel,sale_return,adjust_in,adjust_out,damage,lost), qty_in, qty_out (base), unit_cost, balance_after, avg_cost_after, reference_type/id, user_id — **append-only**; Index(product_id, movement_date) |
| stock_adjustments | adjustment_no (UQ), adjustment_date, type enum(count,damage,lost,correction), reason, status enum(pending,approved,rejected), approved_by |
| stock_adjustment_items | stock_adjustment_id, product_id, unit_id, qty, base_qty, direction (in/out), unit_cost |

### 9.8 Accounting र Expense
| Table | मुख्य Columns |
|---|---|
| accounts | code (UQ), name, name_np, type enum(asset,liability,income,expense,equity), is_cash, is_bank, opening_balance, is_system |
| transactions | voucher_no (UQ), date, source (morph), narration, reversed_by_id null |
| transaction_lines | transaction_id, account_id, debit, credit, party (morph null) |
| expenses | expense_no (UQ), expense_date, expense_category_id, amount, method, account_id, description, receipt_path, status, approved_by, soft delete |

**FK नीति:** कारोबार table मा `restrictOnDelete` — master data मेटाउँदा इतिहास नहराओस्। Financial record को delete छैन, **cancel/reversal** मात्र।

---

## 10. Role र Permission Matrix

Permission नाम `resource.action` (जस्तै `sale.create`, `purchase.confirm`, `customer.credit_override`)। Super Admin ले Filament बाट परिवर्तन गर्न सक्छ।

| Module | Super Admin | Owner/Manager | Sales Staff | Store Keeper | Accountant |
|---|---|---|---|---|---|
| Users / Roles / Settings | ✅ | Settings मात्र | — | — | — |
| Product / Category / Unit | ✅ | ✅ | हेर्ने | ✅ | हेर्ने |
| Price (Retail/Wholesale) बदल्ने | ✅ | ✅ | — | — | — |
| Purchase | ✅ | ✅ | — | Draft बनाउने | हेर्ने |
| Purchase Confirm / Cancel | ✅ | ✅ | — | — | — |
| POS / Sale | ✅ | ✅ | ✅ | — | हेर्ने |
| Wholesale rate प्रयोग | ✅ | ✅ | अनुमति दिए | — | — |
| Min price भन्दा तल बेच्ने | ✅ | ✅ | — | — | — |
| उधारो बिक्री | ✅ | ✅ | ✅ (limit भित्र) | — | — |
| Credit Limit नाघ्ने (override) | ✅ | ✅ | — | — | — |
| Sale Cancel | ✅ | ✅ | — | — | — |
| Sales Return | ✅ | ✅ Approve | Request | — | हेर्ने |
| Purchase Return | ✅ | ✅ | — | Request | हेर्ने |
| Stock Adjustment | ✅ Approve | ✅ Approve | — | Request | हेर्ने |
| Customer / Supplier | ✅ | ✅ | Customer थप्ने | Supplier हेर्ने | ✅ |
| Payment Collection | ✅ | ✅ | ✅ | — | ✅ |
| Supplier Payment | ✅ | ✅ | — | — | ✅ |
| Expense | ✅ Approve | ✅ Approve | — | — | Entry |
| Accounting / P&L | ✅ | ✅ | — | — | ✅ |
| Reports | सबै | सबै | आफ्नै बिक्री | Stock reports | Financial |
| Audit Log | ✅ | हेर्ने | — | — | — |

**Maker–Checker:** Stock Adjustment, Expense, Sales Return — बनाउने र स्वीकृत गर्ने फरक व्यक्ति। Sales Staff ले Cost/Profit कहीँ देख्दैन।

---

## 11. Invoice Printing Architecture (A4 + 80mm) ★

| Format | प्रविधि | सामग्री |
|---|---|---|
| **A4** | Blade template → mPDF (PDF download) र HTML print preview | Logo, पसलको नाम (नेपाली/English), ठेगाना, PAN/VAT, फोन, Invoice नं, BS + AD मिति, ग्राहक (विद्यालय भए PAN), सामान, **Unit** (२ दर्जन), Rate, Discount, VAT, Grand Total, अक्षरमा रकम, Paid, Due, भुक्तानी माध्यम, **हालसम्मको कुल बाँकी** (उधारो ग्राहक), Signature, Terms |
| **80mm Thermal** | HTML + `@page { size: 80mm auto; margin: 0 }`, browser print | Logo/नाम, ठेगाना, Invoice नं, मिति-समय, सामान-Qty-Unit-Rate-Amount, Discount, VAT, Total, Paid, Due, धन्यवाद सन्देश |

- एउटै `InvoiceRenderer` ले एउटै data (`InvoiceData` DTO) बाट दुवै format बनाउँछ → दुई ठाउँमा फरक हिसाब हुने सम्भावना छैन।
- POS मा Save पछि **default format** (Settings) बाट तुरुन्त print; "A4 / 80mm" बटनबाट अर्को पनि।
- 58mm option पनि (Settings), font Mukta, ~४२ अक्षर प्रति लाइन (80mm)।
- Reprint मा "**प्रतिलिपि / REPRINT**" छाप र `print_count` बढ्छ।
- यही renderer बाट: Return Receipt, Payment Receipt, Customer Statement, Purchase Invoice।
- सबै पसल विवरण `settings` बाट — hard-code छैन।

---

## 12. महत्त्वपूर्ण Business Rules

1. Stock बिना बिक्री हुँदैन — checkout भित्र `lockForUpdate` गरेर फेरि जाँच।
2. Failed transaction ले stock/paisa छुँदैन (पूरै rollback)।
3. हरेक stock परिवर्तन `stock_movements` मा; हरेक paisa परिवर्तन `transaction_lines` र party ledger मा।
4. Confirmed purchase/completed sale edit हुँदैन — cancel (reversal) गरेर नयाँ बनाउने।
5. Purchase cancel: त्यो सामान पहिले नै बिक्री भएर stock पुग्दैन भने cancel रोकिन्छ (Purchase Return प्रयोग गर्नुपर्छ)।
6. Return quantity ≤ (मूल qty − पहिले फिर्ता भएको)।
7. Duplicate barcode/code रोक्न DB UNIQUE + form validation दुवै।
8. Invoice नम्बर दोहोरिँदैन र बीचमा छुट्दैन (`document_sequences` + lock)।
9. Double-click ले दुई बिल बन्दैन (`idempotency_key`)।
10. उधारो नियम Section 5.3; मूल्य नियम Section 6।
11. Financial record मेटिँदैन; soft delete master data मा मात्र।
12. नयाँ आर्थिक वर्षमा नम्बर १ बाट; customer/supplier बाँकी स्वतः अगाडि सर्छ (ledger चलिरहन्छ)।

---

## 13. Stock, Profit र Workflow रणनीति

### 13.1 Stock Calculation
```
current_stock = Σ qty_in − Σ qty_out   (stock_movements, base unit मा)
```
- `products.current_stock` छिटो पढ्न cache मात्र; हरेक रात `stock:reconcile` ले ledger सँग मिलाउँछ, फरक भए Super Admin लाई alert।
- **WAC update (stock in हुँदा):**
  `new_avg = (old_stock × old_avg + in_qty × in_cost) ÷ (old_stock + in_qty)`
- Stock out (sale, damage, lost, purchase return) ले avg बदल्दैन; त्यो बेलाको avg नै `unit_cost` मा snapshot।
- Sales return: मूल `sale_items.unit_cost` मा stock फर्किन्छ (avg फेरि गणना)।
- Purchase other charges (ढुवानी) — line value अनुपातमा बाँडेर landed cost मा।
- Stock Valuation = Σ(current_stock × avg_cost)।
- Low stock: `current_stock <= min_stock`; Out-of-stock: `<= 0`।

### 13.2 Profit Calculation
```
Net Sales     = Sales (VAT बाहेक) − Item/Bill Discount − Sales Return
COGS          = Σ sale_items.cost_total − Σ returned (मूल cost मा)
Gross Profit  = Net Sales − COGS
Inventory Loss= Damage + Lost + Negative count adjustments (cost मा) − Positive adjustments
Net Profit    = Gross Profit − Approved Expenses − Inventory Loss
```
- "Sales − कुल Purchase" कहिल्यै होइन; purchase त stock (asset) मा जान्छ।
- VAT आम्दानी होइन — VAT Payable / Receivable छुट्टै account।
- Product-wise / Category-wise / User-wise profit पनि `sale_items` snapshot बाट।

### 13.3 Accounting Posting (system आफैं)
| Event | Debit | Credit |
|---|---|---|
| Cash/Bank/QR बिक्री | Cash / Bank | Sales, VAT Payable |
| उधारो बिक्री | Customer Receivable | Sales, VAT Payable |
| बिक्रीको लागत | COGS | Inventory |
| ग्राहकबाट असुली | Cash / Bank | Customer Receivable |
| Purchase confirm | Inventory, VAT Receivable | Supplier Payable / Cash |
| Supplier भुक्तानी | Supplier Payable | Cash / Bank |
| Expense | Expense | Cash / Bank |
| Damage / Lost | Inventory Loss | Inventory |
| Sales Return | Sales Return, VAT Payable | Cash / Receivable (+ Inventory ← COGS) |

यसले Cash Book, Bank Book, Receivable, Payable, P&L — सबै एउटै स्रोतबाट निकाल्छ, र "Cash प्राप्त", "उधारो बिक्री", "असुली", "Supplier भुक्तानी", "खर्च" छुट्टाछुट्टै देखिन्छन्।

### 13.4 Sales (POS) Workflow
```
Scan/खोज → PriceResolver (tier + unit) → Cart (unit बदल्न मिल्ने)
 → Item/Bill discount → VAT → Customer छान्ने (group अनुसार tier स्वतः)
 → Payment (Cash/Bank/QR split, partial, credit) → Credit limit जाँच
 → [DB::transaction]
     sequence lock → invoice no
     product rows lockForUpdate (id क्रममा — deadlock नहोस्)
     stock जाँच → stock_movements (sale) → current_stock घटाउने
     sale, sale_items (cost snapshot), sale_payments
     customer ledger, journal posting, audit log
   [commit]
 → Print (A4 / 80mm)
```
Hold: cart `held_bills` मा, stock नछोई। Resume गर्दा मूल्य/stock फेरि जाँचिन्छ।

### 13.5 Purchase Workflow
```
Draft (stock नछुने, edit मिल्ने) → Confirm [transaction]:
   base qty गणना → landed cost → stock_movements (purchase) → WAC update
   supplier ledger, journal, payment (भए)
→ Cancel [transaction]: stock पुग्छ कि जाँच → उल्टो movement + reversal journal
→ Return: original line बाट qty validation → stock out → refund वा due घटाउने
```

---

## 14. स्वीकृत गर्नुपर्ने निर्णयहरू (Default सहित)

| # | निर्णय | सल्लाह (Default) | विकल्प |
|---|---|---|---|
| D1 | Costing विधि | **Moving Weighted Average** (stationery मा batch छैन) | FIFO layers (जटिल) |
| D2 | VAT | Product अनुसार `vat_applicable`, दर Settings बाट (१३%); पसल VAT दर्ता नभए VAT off | सबैमा एउटै |
| D3 | Stock unit | Base unit मा `decimal(14,3)` | integer मात्र (Kg/Meter नमिल्ने) |
| D4 | विद्यार्थीको उधारो | विद्यार्थी र विद्यालयको खाता छुट्टै, बिलमा "कसको खातामा" छान्ने | विद्यार्थीको बाँकी विद्यालयमा जोड्ने |
| D5 | Wholesale rate | Customer/group अनुसार स्वतः + POS बाट बदल्ने (permission सहित) | हातैले मात्र |
| D6 | Thermal print | Browser print (HTML) | ESC/POS सिधा |
| D7 | Invoice नम्बर | `INV-083/084-0001`, print मा नेपाली अंक | ASCII मात्र |
| D8 | Opening stock / ग्राहक बाँकी | Excel template बाट import | हातैले |
| D9 | IRD/CBMS e-billing | अहिले बाहिर, पछि जोड्न मिल्ने structure | — |
| D10 | Backup | हरेक रात `mysqldump`, ३० दिन | — |

---

## 15. Development Phases

| Phase | काम | मुख्य परीक्षण |
|---|---|---|
| 1 | Architecture (यो document) | — |
| 2 | Auth, Users, Roles/Permissions, Settings, Fiscal Year, Audit Log, `app:create-super-admin` | Role अनुसार access |
| 3 | Category, Brand, Unit, **Product Units + Retail/Wholesale मूल्य**, Barcode, Import/Export | Duplicate barcode, conversion validation |
| 4 | **Customer Groups + Customer (विद्यार्थी/शिक्षक/विद्यालय)**, Supplier, Purchase (Draft→Confirm→Cancel) | Landed cost, WAC, base qty |
| 5 | Stock ledger, Adjustment (maker-checker), Opening stock, Reconcile, Alerts | Ledger = current_stock |
| 6 | POS, Hold/Resume, Split/Credit payment, **A4 + 80mm Invoice** | दुई counter एकैपटक, double-click, credit limit, real printer |
| 7 | Sales Return / Exchange, Purchase Return | Return qty सीमा, cost reversal |
| 8 | **उधारो Ledger**, Payment collection + allocation, Supplier payment, Expenses | Ledger balance, ageing |
| 9 | Accounting (Cash/Bank book, P&L) + सबै Reports (PDF/Excel/CSV) | Trial balance = ०, report = ledger |
| 10 | Dashboard, Notifications, Audit view, Optimization, Pest tests, Deployment guide (नेपालीमा) | पूरा workflow MySQL मा |

हरेक Phase पछि: Implementation Summary (project मा), Test Result, अर्को Phase को योजना।
