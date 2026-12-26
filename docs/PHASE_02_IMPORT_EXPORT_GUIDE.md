# Phase 2 import and export guide

## Import

Open Leads, then Import. You need `leads.import` and `leads.create`.

1. Choose a CSV or XLSX file: at most 10 MB, 10,000 rows and 100 columns. The first sheet is read. Comma, semicolon and tab files work, including the UTF-16 files that Meta exports.
2. Review the suggested column for each field and change it if needed. Nothing has been saved yet. Check the file again after a change.
3. Choose what happens to duplicates:
   - **Skip** (default).
   - **Update** the existing lead. Needs `leads.update`. Only leads you can see and that are not archived are updated, and a blank cell never erases a value.
   - **Create** a separate lead. Needs `leads.override_duplicates`.
4. Confirm. A file can be confirmed once.
5. Read the result, or download the rows that were left out with their row number and reason.

Templates in both formats are on the same page.

### Meta Lead Ads files

The Meta columns are recognised, such as `created_time`, `campaign_id`, `is_organic` and `platform`. The marks `l:`, `ag:`, `as:`, `c:`, `f:` and `p:` are removed only from the matching column. IDs stay exact text. Meta's `CREATED` becomes the default status. The extra questions on your form are added to the requirement. There is no live connection to Meta in Phase 2.

## Export

Export selected leads, the filtered list, or everything you can see, as CSV or XLSX, up to 10,000 rows. You need `leads.export`. A value that a spreadsheet would run as a formula gets a leading apostrophe. Phone numbers such as `+919000000000` are unchanged. Dates use the organization's time zone.
