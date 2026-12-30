# CSV import and export

[Project README](../README.md) · [Documentation home](README.md)

CSV files move **cost configurations**. They are not monthly settlements or [complete backups](administration.md#backups). Both actions require an administrator account.

## Export costs

Download all costs matching the current search and filters under **Costs → Export CSV**, across all pages and in the current grouping and sort order. The file streams directly over an administrator-protected download link. Includes payers, schedules, split rules, budgets, notes and price changes. UTF-8 CSV with a semicolon separator and localized decimal amounts works with Excel and LibreOffice; this exports expense configuration, not a monthly settlement or backup.

## Import costs

Open **Costs → Import CSV** and complete the four steps:

1. Upload a UTF-8 CSV and choose its separator: semicolon (the SplitNest export default) or comma.
2. Assign columns. English and German SplitNest export headers are recognized; review the required fields and optional mappings.
3. Assign payers, participants and budgets to existing local records, then choose an import mode. Create missing people or budgets separately. Numbers in CSV are labels, never local record IDs; ambiguous names require an explicit choice.
4. Review the complete preview, including errors and proposed removals. Choose **Apply this preview** and confirm. Replacement requires an additional explicit confirmation.

| Mode | Result |
| --- | --- |
| **Add only new costs** (default) | Keep existing matches unchanged and skip identical repeated rows. |
| **Add all costs** | Create a separate cost for every valid row, including deliberate duplicates. |
| **Replace all costs** | Update unique matches in place, create new costs and remove every unmatched current cost. |

Matching uses the cost name, assigned payer, first month and interval. Names ignore case and surrounding whitespace. Amounts, shares, notes and budgets do not change this identity. CSV IDs are ignored. Replacement matches keep their local IDs and reimbursements; changing an identity creates a new cost instead. Removal is blocked when reimbursements still refer to the cost.

Reading and previewing a file changes nothing. All rows must be valid; confirmation applies the complete preview in one transaction. If the file, assignments or household data change, create a fresh preview. Saved monthly statements stay unchanged. Take a [backup](administration.md#backups) before replacing the entire cost configuration.

## File format

- UTF-8 CSV, at most **1 MiB**, **500 cost rows**, **50 columns** and **16 KiB per cell**.
- Amounts use comma or dot decimals without thousands separators. Only EUR is supported.
- Quote fields containing separators or line breaks; escape a quote inside a quoted field as two quotes.
- Use months as `YYYY-MM`. Supported intervals are `0` (one-off), `1`, `3`, `4`, `6` and `12` months.
- Split values: `equal`, `income`, `percentage` or `personal`. Shares can use `Alex | Sam` or `Alex (60%) | Sam (40%)`.
- Calculation values: `due` or `monthly`. Price changes can use `2027-03: 25.99 EUR | 2027-09: 28.00 EUR`. Exported translated values also work.
- ID, next-billing and next-amount columns are ignored on import. Missing optional columns use no budget, price changes, notes or end month, and billing on the due date.
- Text is stored literally; formulas are never executed. Spreadsheet-protection apostrophes from an export remain literal text.

For a starting template, export your existing costs and review the imported preview.

---

[Household planning](household-planning.md) · [Backups](administration.md#backups)
