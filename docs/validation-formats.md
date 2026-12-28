# Iranian field validation formats

## Contract

Contact, identity, address and bank fields are validated against fixed Iranian
formats by the API. Patterns live in `App\Support\IranianFormats` and are reused
by every FormRequest. The frontend must apply the same formats before submit;
server-side validation returns `422` with the field key on mismatch.

- **Digits only:** separators (dashes, spaces, parentheses), Persian letters or
  any non-digit characters are **not** accepted. Strip/reject them on the client.
- **Digit normalization:** Persian (`۰-۹`), Arabic-Indic (`٠-٩`) and fullwidth
  (`０-９`) digits are normalized to ASCII `0-9` by middleware before validation
  (see `docs/digit-normalization.md`). No client-side conversion is needed,
  though the UI may still normalize input for consistency.
- **Strings:** send every field as a JSON string.

## Formats

| Field(s) | Rule | `IranianFormats` constant |
|---|---|---|
| Mobile: `contact_mobile`, `financial_manager_mobile`, `referrer_phone`, `customer_phone` (`phone_type = phone` contact forms use `phone`) | `^09\d{9}$` — 11 digits starting with `09` | `MOBILE` |
| Phone: admin `phone`, lead `phone` / `phones[].number`, supplier `phones[].number`, customer address `phone_number` and relation `phone` | `^(09\d{9}|0\d{9,10})$` — mobile `09` + 9 digits, or any landline starting `0` (10–11 digits total) | `PHONE` |
| Landline: supplier `landline` | `^0\d{9,10}$` — 10–11 digits starting with `0` | `LANDLINE` |
| Extension: `phone_extension`, `extension`, `phones[].extension` | `^\d{1,5}$` — 1 to 5 digits | `EXTENSION` |
| Legal national ID: `national_id` | `^\d{11}$` — exactly 11 digits | `NATIONAL_ID` |
| National code: `national_code`, `check_national_id` | `^\d{10}$` — exactly 10 digits | `NATIONAL_CODE` |
| Economic code: `economic_code` | `^\d{1,14}$` — 1 to 14 digits | `ECONOMIC_CODE` |
| Postal code: `postal_code` | `^\d{10}$` — exactly 10 digits | `POSTAL_CODE` |
| Bank account: `account_number`, `bank_account_number` | `^\d{1,16}$` — 1 to 16 digits | `BANK_ACCOUNT` |
| Card number: `card_number`, `bank_card_number` | `^\d{16}$` — exactly 16 digits | `BANK_CARD` |
| Sheba: `sheba_number`, `bank_sheba_number` | `^IR\d{24}$` — `IR` + 24 digits (26 chars, uppercase `IR`) | `SHEBA` |

## Where enforced

| Flow | Doc |
|---|---|
| Suppliers create/update, phone and bank-account CRUD, import (per-row via the same rules) | `docs/flows/11-suppliers.md` |
| Lead create/update, funnel 1-1 advance, customer lead form, referrer phone | `docs/flows/13-crm-leads.md` |
| Customer create/update, addresses, relations | `docs/flows/14-crm-customers.md` |
| Pre-invoice create (funnel 4 shop data, customer identity) | `docs/flows/18-cart-and-order.md`, `docs/flows/19-pre-invoice-to-invoice.md` |
| Credit customer confirmation (`customer_phone`) | `docs/flows/20-credits.md` |
| Supply order settlement (`check_national_id`), payment request bank fields | `docs/flows/21-supply-orders.md`, `docs/supply-order-finance.md` |
| Admin create/update (`phone`) | `docs/roles-permissions.md` |

## Errors

- A format mismatch returns `422` with `errors.<field>` (for nested payloads:
  `errors.phones.0.number`, `errors.bank_accounts.0.sheba_number`,
  `errors.addresses.0.postal_code`, etc.).
- An extension sent when `phone_type` / `phones[].type` is not `fixed` still
  returns `422` on the extension key.
- Legacy rows saved before these formats were enforced are **not** rewritten;
  editing such a row requires correcting the field to a valid format first.