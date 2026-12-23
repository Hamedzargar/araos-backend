# Digit normalization (Persian / Arabic / fullwidth)

## Contract

Clients may send Persian (`۰-۹` U+06F0–U+06F9), Arabic-Indic (`٠-٩`
U+0660–U+0669), or fullwidth (`０-９` U+FF10–U+FF19) digits anywhere. The API
normalizes every Unicode decimal digit (`\p{Nd}`) to ASCII `0-9` **before
validation and storage**, so `۱۲۳` and `123` are equivalent.

- Middleware: `App\Http\Middleware\NormalizeDigits` runs on every API request
  and normalizes all string inputs (query, form body, JSON), recursively.
- Secrets and emails are excluded: `password`, `password_confirmation`,
  `current_password`, `token`, `secret`, `api_key`, `email`, `*_email`.
- Numeric columns are stored as numbers; string columns that hold digit-only
  values are normalized too.
- Persian/Arabic/fullwidth are always mapped. Other `\p{Nd}` scripts are mapped
  when the `intl` extension is available.

## Covered fields

All string inputs are covered. The fields that matter most:

| Area | Fields |
|---|---|
| Amounts / quantities / dimensions / weights | `amount`, `quantity`, `unit_price`, `line_total`, `total`, `tax_amount`, `discount_amount`, `weight`, `length`, `width`, `height`, `box_*`, `capacity`, `minutes`, `days`, `rate`, `percent`, `budget`, `volume`, `headcount` |
| Contact | `phone`, `phone_number`, `mobile`, `contact_mobile`, `landline`, `financial_manager_mobile`, `referrer_phone`, `extension` |
| Identity | `national_id`, `national_code`, `economic_code`, `registration_number`, `sepidar_code`, `supplier_sepidar_code` |
| Bank | `account_number`, `card_number`, `sheba_number`, `bank_account`, `bank_snapshot.*` |
| Address | `postal_code` |
| Codes / dates / times | `lead_code`, `pre_invoice_code`, `coupon.code`, `sku`, `supplier_sku`, `box_dimensions`, Jalali dates/times (`1405/07/28`, `13:05`) |

## One-time cleanup

Existing rows are normalized by the `normalize_existing_digits` migration. To
re-run manually:

```bash
php artisan digits:normalize --dry-run
php artisan digits:normalize
```

The command uses `config/digit_normalization.php` (table → columns).

## Encoding & PDF

- PostgreSQL stores text as `UTF8` (`server_encoding = UTF8`,
  `client_encoding = UTF8`). The `????` seen in some terminals is a terminal
  rendering issue, not a storage issue.
- PDFs use the YekanBakh **Fanum** family for Persian/RTL (it includes Persian
  digit glyphs) and the non-Fanum family for LTR. See `App\Support\PdfFonts`.
