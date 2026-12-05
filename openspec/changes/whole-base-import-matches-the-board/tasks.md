# Tasks: whole-base-import-matches-the-board

Board: `screens-src/zuiddrecht/OrImport.dc.html` (design-system main), panel "Een hele base uit een ander product".

## 1. Source and connection

- [x] 1.1 Product tiles (Airtable, Baserow, NocoDB, Nextcloud Tables, Microsoft Lists, Bestand) replace the radio and select in `WholeBaseImport.vue`; the file tile keeps today's upload.
  - 5 Dec (or-x5): tiles in the board's order; the file tile switches the dialog to the one-file import. Nextcloud Tables and Microsoft Lists have no base reader yet, so their tile says so and points at the file tile (DECISION or-x5). Live on Nextcloud 34 + PostgreSQL 16 (e2e `the whole-base screen follows its board`).
- [ ] 1.2 Step 1 with base id and a personal token (never stored, not logged), "Base lezen" through integriq's source adapter, and the read summary line (tables, rows, link fields, time read).
  - 5 Dec (or-x5): the read summary line is built ("Gelezen om 14:37. Tabellen: 2, rijen: 5, koppelvelden: 1", live). Blocked for the token connection: integriq development has only the File and Redmine migration sources (`lib/Migration/Source`), no Airtable, Baserow or NocoDB adapter, and verifying one needs an account at each product, which the fleet does not have. Step 1 reads the product's export until then.

## 2. What is created

- [ ] 2.1 One table per the board: source table, the type it becomes (new or existing), rows, remark (relation, attachments as files with size, history as audit trail, skipped).
  - 5 Dec (or-x5): the table is built with source table, type (always "(nieuw)": a base import creates a new register today), rows and the relation remark per link field, live. Open: the attachment and history remarks wait on 2.2 and on the readers telling attachment and history tables apart.
- [ ] 2.2 Attachments in a base become files on the imported objects, through the scanned upload path.
  - Open (5 Dec, or-x5): the three export readers drop attachment columns today; next run.
  - Findings (5 Dec, or-x5 run 4), for the run that builds it: the rows are written by `ImportPreviewService::writeBulk` through `saveObjects` with validation and events off, which never reaches `FilePropertyHandler`, so a file property in the payload is not stored. Attachments therefore need their own step after each table's commit in `BaseImportRun::importTable`: for every created row (`createdUuids`) add its files to the object through the object file service, where the malware gate runs. Sources: Airtable `multipleAttachments` and NocoDB `Attachment` cells carry `url`, `filename`/`title`, `size` and a mime type (today read as a list of strings); a URL goes through `UrlFileFetchInterface` (its SSRF refusal stays). Baserow `file` cells carry `name`, `visible_name`, `size`; the file itself is only in a zip export. The sizes also give 2.1 its "attachments as files with size" remark.

## 3. Options

- [x] 3.1 "Weergaven overnemen als opgeslagen weergaven" (count from the read).
  - 5 Dec (or-x5): the Baserow, Airtable and NocoDB readers keep each table's record views (forms left out; NocoDB's numeric type 1 is a form); the plan lists them per table and the option shows "Weergaven uit {product} als opgeslagen weergaven overnemen ({count})" only when there are any, ticked by default, above the update checkbox as on the board. `views=true` on confirmBase makes `BaseImportViews` save one private view per source view, owned by the importer, over the table's new type; the finished task says "Opgeslagen weergaven: n". DECISION or-x5: the source view's filters, sorts, hidden fields and layout are not carried (each product describes them in its own terms; a view that shows every record is safer than one that silently drops some). BaseImportViewsTest, reader tests (3 products), BaseImportRunTest, Jest 14 green; live on Nextcloud 34 + PostgreSQL 16: Baserow fixture read with views Taken: Alle taken, Per status; import saved 2 views over the Taken type; e2e `import-base.spec.ts` 3/3 green.

- [x] 3.2 The conflict policy as the board's checkbox "Bestaande records met hetzelfde kenmerk bijwerken in plaats van dubbel maken", translated; no raw policy ids in the UI.
  - 5 Dec (or-x5): ticked sends `upsert`, unticked `create-only`; Jest and the live e2e assert no policy id is shown.
- [x] 3.3 "Alles importeren in één keer" or "Eerst een proefimport van 100 rijen".
  - 5 Dec (or-x5): `trial=true` on confirmBase; `BaseSet::firstRows(100)` trims every table and the job's total counts the trimmed rows (BaseSetTest, BaseImportRunTest). Live trial import completed (job parameters.trial true).

## 4. Job panel

- [x] 4.1 The job report carries progress per table while running; the panel shows base, starter, start time, tables and rows done, and a status and outcome per table.
  - 5 Dec (or-x5): the report already gains each table as it finishes (`BaseImportRun::progress`); the panel names the base, the starter and start time, tables and rows done of their totals, and per table Klaar with its records, Bezig or Wacht. Live: "Started 14:37 by admin. Tables: 2 of 2. Rows: 5 of 5." Rows within the running table are not counted until it finishes.
- [x] 4.2 Rolling back a base import within 7 days.
  - 5 Dec (or-x5): the job report records the uuids each table created and `finishedAt`; `POST /api/import-previews/base/{id}/rollback` (administrators, `BaseImportRollback`) deletes those objects through the normal delete path (trash, referential rules), once, until 7 days after the end. Updated objects, the register and its types stay (DECISION or-x5: they may hold objects that did not come from this import). The panel offers "Terugdraaien" with a confirmation. BaseImportRollbackTest 4 green; live on Nextcloud 34 + PostgreSQL 16: rolled back 5 of 5 created objects, both schemas empty afterwards, a second rollback answers 400.

## 5. Tests

- [x] 5.1 Jest for the panel states; `tests/e2e/ci/import-base.spec.ts` extended to the board's flow; a board comparison screenshot at the board's size.
  - 5 Dec (or-x5): `WholeBaseImport.spec.js` 9 green (tiles, step 2, options, running and finished panel); `import-base.spec.ts` gains `the whole-base screen follows its board`, 3 of 3 green on Nextcloud 34 + PostgreSQL 16 with OpenRegister at this branch; screenshots at 1440x1100 (step 2 and the finished task) compared with the board's panel: same order of tiles, steps, table columns, options and per-table outcome. Differences that remain are the open tasks 1.2, 2.1 (attachment and history remarks), 3.1 and 4.2.
