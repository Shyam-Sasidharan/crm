# Phase 2 performance report

Measured on 26 December 2026. Raw figures: [benchmark.json](evidence/phase2/benchmark.json).

## Method

`php artisan crm:benchmark-leads` creates a synthetic organization in `crm_e2e_testing` inside a transaction, calls the real API endpoints in the same process, checks that each call returns the number of leads it should, and rolls everything back. Afterwards it compares row counts and import files with the values from before: they were unchanged.

- Reads: one untimed warm-up, then 30 timed runs. Exports: 3 runs. Imports: 1 run.
- Import files hold as many rows as the size being measured. 5% are duplicates and 5% are invalid on purpose, and the results matched exactly.
- PHP 8.2.4, MariaDB 10.4.27, Windows, on the development computer.

## Reads: median / P95 in milliseconds

| Request | 100 leads | 1,000 leads | 10,000 leads | Queries |
|---|---|---|---|---|
| List, first page | 18 / 24 | 20 / 25 | 29 / 33 | 9 |
| List, last page | 19 / 22 | 22 / 25 | 51 / 56 | 9 |
| Name search | 16 / 18 | 25 / 31 | 44 / 65 | 9 |
| Combined filters | 14 / 16 | 21 / 25 | 25 / 28 | 9 |
| Sorted by priority | 19 / 21 | 21 / 24 | 41 / 51 | 9 |
| List for assigned leads only | 19 / 22 | 21 / 24 | 30 / 33 | 9 |
| Lead details | 11 / 13 | 10 / 15 | 10 / 15 | 10 |
| Lead history | 10 / 13 | 10 / 13 | 11 / 14 | 11 |
| Dashboard with staff figures | 28 / 45 | 64 / 68 | 315 / 369 | 19 |

The number of queries does not grow with the number of leads.

## Files: seconds, with extra memory

| Operation | 100 rows | 1,000 rows | 10,000 rows |
|---|---|---|---|
| CSV export | 0.06 | 0.25 | 3.2 (14 MB) |
| XLSX export | 0.14 | 1.2 | 15.6 (128 MB) |
| CSV import, preview | 0.04 | 0.09 | 0.6 (17 MB) |
| CSV import, confirm | 0.15 | 1.1 | 12.6 (18 MB) |
| XLSX import, preview | 0.09 | 0.5 | 4.8 (49 MB) |
| XLSX import, confirm | 0.18 | 1.5 | 15.1 (49 MB) |

## Limits of these figures

- They exclude the network, the web server and the browser.
- One request ran at a time. Behaviour with many simultaneous users was not measured.
- Imports and exports run inside the request. The limit is 10,000 rows for each, and a production server needs a request time limit above 30 seconds and a PHP memory limit of at least 256 MB for the largest files. Use CSV for the largest exports.
