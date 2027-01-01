# Proposal: whole-base-import-matches-the-board

## Why

The "whole base" import (REQ-IPC-006, archived with import-preview-and-conflict-policy) works end to end, but the board `screens-src/zuiddrecht/OrImport.dc.html` on design-system main draws more than was built. The board comparison of 5 Dec found these differences; boards are canon, so the screen follows the board.

## What changes

- The source is chosen from product tiles: Airtable, Baserow, NocoDB, Nextcloud Tables, Microsoft Lists, and a file (CSV, Excel, JSON). Today a radio and a select offer three products.
- Step 1 "verbinden" connects to a running base with the base id and a personal token that is used for this import only and then forgotten, and "Base lezen" reports what it read (tables, rows, link fields, time). Today the administrator uploads an export. Reading a running installation is the source-adapter shape handed to integriq (`migration-source-adapters`, integriq#2001); this change wires the screen to it.
- Step 2 "wat er wordt gemaakt" is one table: source table, the type it becomes (marked new), rows, and a remark per table (a link field becomes a relation, attachments become files with their total size, a history table becomes audit trail on its parent). Today title and slug inputs per table and a separate relations list.
- Options as the board draws them: take over the product's saved views; update existing records with the same key instead of creating duplicates (replaces the raw `upsert` select, labels translated); import everything at once or a trial import of the first 100 rows.
- The job panel names the base, who started it and when, tables and rows done so far, and a status and outcome per table while it runs; rolling back is possible for 7 days.

## Impact

`src/modals/register/WholeBaseImport.vue`, `wholeBase.js`, `ImportPreviewController` (trial size, saved views, progress per table in the job report), `BaseImportRun`. New strings in every locale. Depends on integriq's source adapters for the token connection.
