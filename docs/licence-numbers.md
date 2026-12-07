# Licence numbers: Civil Aviation and IATA, each with a switch

**Asked (2026-12-08):** Civil Aviation and IATA registration numbers, each with an on/off switch in the settings, and
printed on the invoices and tickets the agency issues: a number switched off, or empty, is left out cleanly with its
label.

**How the request fits this system.** The brief was written for an "Agent Portal" with a profile per agent. This system
has none: Bhabaghure is the only issuer of every invoice (B2B agencies are billed *clients*, never issuers). The
company's details — logo, name, contact, address — are in **Admin → Site settings**, so that is where the numbers are.
E-tickets and vouchers are files staff upload (the airline's or supplier's), not documents this system makes, so
nothing can be printed on them. Decided with the recommended options (2026-12-08):

1. **One company-wide card**, Site settings → **Licences**, replacing the old "Licence" card.
2. **Civil Aviation starts on** with the number already in use (0017318), so nothing changes on live until someone
   switches it off. IATA starts empty and off.
3. **Every document we make follows the switches:** the A4/A5 invoice and quotation letterhead (screen and PDF), the
   slip and delivery receipt, the package and visa brochures, and on the website the footer and the About section.
4. **Wording:** "Civil Aviation: 0017318 · IATA: 42312345" on invoices, quotations and slips, replacing the old
   "Tax No: Civil Aviation No- 0017318". Brochures and the website keep their bilingual wording ("Civil Aviation
   registration no." / "IATA no." / "IATA accreditation no.").

## The card

Each number has a switch. While a switch is on its number field shows and must be filled in; switched off, the field
hides and the number is **kept** (switched on again, it is back) but printed nowhere.

- **Civil Aviation number:** up to 40 characters, letters, digits, spaces, `/`, `.` and `-`, starting with a letter or
  digit.
- **IATA number:** IATA's agency code, 7 or 8 digits (7 and a check digit), written with or without spaces and dashes
  ("42-3 1234 5"); saved as its digits ("42312345").

Only staff who edit Site settings change it (the `cms.manage` permission, as every card).

## How it works

- **The setting:** `site_settings` key `licences`, `{ civilAviation: { number, enabled }, iata: { number, enabled } }`
  (`App\Http\Controllers\Api\V1\Public\SiteSettingKeys::LICENCES`). `App\Support\Licences` normalizes it and gives
  `shown()`: each number only while switched on and filled in, else null. `GET admin/settings` always sends both
  numbers with their switches; `PUT admin/settings/licences` saves them and revalidates the website.
- **The migration** `2026_12_08_100000_site_setting_licences` moved the old `civilAviationNo` setting into `licences`,
  switched on, and removed it; a `licences` setting already there is never overwritten. `down()` moves it back. A new
  database has nothing to move: the content seed writes `licences` itself from `settings.json`.
- **The website** gets `civilAviationNo` and `iataNo` in `GET public/settings` — `shown()`, so null while switched off,
  never the switches or a switched-off number. The names are the ones the website always read, so a website still on
  the previous build keeps working through a deploy.
  - Footer: one line, "Civil Aviation registration no. … · IATA accreditation no. …", each part only when shown; no
    line when neither is.
  - About: the numbers shown open the last paragraph, one sentence each. The licence fact card shows the Civil
    Aviation number, else the IATA one, else no card.
- **Documents** (`App\Services\Invoices\InvoiceView::company()`, shared by invoices, quotations, slips and brochures):
  `civilAviationNo` and `iataNo`, null while not shown.
  - Invoice and quotation letterhead: one line under Email/Mobile, both numbers on it, so the A4 letterhead keeps its
    fixed 42 mm (the pre-printed pads) whatever is switched on; no line when neither is. With the header off nothing
    prints there, as before.
  - Slip and delivery receipt: the same line under the phone numbers.
  - Package and visa brochures: beside the website at the foot.
- **Stored PDFs** (invoices, quotations, package, visa and landing-page brochures) are keyed on `Licences::fingerprint()`
  as well, so switching a number or changing it prints new PDFs at once. Invoice template 13, brochure template 9.

## Tests

- `api/tests/Feature/LicenceNumbersTest.php`: the seed and the migration (both ways), validation, saving and switching,
  what the website gets, the invoice/A5/slip letterhead line in each combination, the visa brochure and the PDF key.
- `api/tests/Feature/InvoicePdfTest.php` → `the_licence_numbers_switched_on_print_in_the_letterhead_…`: on the real PDF,
  the line is inside the letterhead, the page count unchanged; switched off, neither label is in the PDF.
- `admin/e2e/licence-numbers.spec.ts`: the card's switches, the fields' errors, and what the website gets.
