# Tasks: whole-base-import-matches-the-board

Board: `screens-src/zuiddrecht/OrImport.dc.html` (design-system main), panel "Een hele base uit een ander product".

## 1. Source and connection

- [ ] 1.1 Product tiles (Airtable, Baserow, NocoDB, Nextcloud Tables, Microsoft Lists, Bestand) replace the radio and select in `WholeBaseImport.vue`; the file tile keeps today's upload.
- [ ] 1.2 Step 1 with base id and a personal token (never stored, not logged), "Base lezen" through integriq's source adapter, and the read summary line (tables, rows, link fields, time read).

## 2. What is created

- [ ] 2.1 One table per the board: source table, the type it becomes (new or existing), rows, remark (relation, attachments as files with size, history as audit trail, skipped).
- [ ] 2.2 Attachments in a base become files on the imported objects, through the scanned upload path.

## 3. Options

- [ ] 3.1 "Weergaven overnemen als opgeslagen weergaven" (count from the read).
- [ ] 3.2 The conflict policy as the board's checkbox "Bestaande records met hetzelfde kenmerk bijwerken in plaats van dubbel maken", translated; no raw policy ids in the UI.
- [ ] 3.3 "Alles importeren in één keer" or "Eerst een proefimport van 100 rijen".

## 4. Job panel

- [ ] 4.1 The job report carries progress per table while running; the panel shows base, starter, start time, tables and rows done, and a status and outcome per table.
- [ ] 4.2 Rolling back a base import within 7 days.

## 5. Tests

- [ ] 5.1 Jest for the panel states; `tests/e2e/ci/import-base.spec.ts` extended to the board's flow; a board comparison screenshot at the board's size.
