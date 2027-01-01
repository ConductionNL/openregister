# Tasks: notes-leaf-rich-text-lock-export

## 1. Rich text

- [x] 1.1 Markdown subset stored and sanitised on render.
  - Built 5 Dec 2026 (or-05): nextcloud-vue#2838 `parseNoteBlocks()` / `parseInline()` and `CnNoteBody`'s `markdown` (headings `#` to `###`, bullet and numbered lists, strong, emphasis, links through `safeHref`; raw HTML stays a text node), turned on in `CnNotesTab` and `CnNotesCard`; OpenRegister takes it with nextcloud-vue 2.312.0-dev.14 (#11847). The note is stored as typed (Markdown).
  - Open: the note is rendered by the notes leaf in `@conduction/nextcloud-vue`, not in this repository; the sanitised render (and 1.2's editor) lands there.
- [x] 1.2 Text editor when the Text app is present, textarea otherwise.
  - Built 5 Dec 2026 (or-05): nextcloud-vue#2872. `CnNoteComposer` mounts the Text app's Markdown content editor (`OCA.Text.createMarkdownContentEditor`, else `createEditor`) when Text is on the page, and keeps the plain box without it, when it cannot mount, or with `textEditor: false`. Mentions keep the stored `@"<id>"` spelling (Text's mention links are translated both ways), so the notes leaf still notifies on them. Tests: `tests/components/CnNoteComposerTextEditor.spec.js` (9). OpenRegister takes it with the next nextcloud-vue -dev build.

## 2. Lock

- [x] 2.1 `POST .../notes/{id}/lock` sets verb `note-locked`, records actor
      and time, audits on the object.
- [x] 2.2 Edit and delete refused with 423 on a locked note.

## 3. Export

- [x] 3.1 Journal sheet PDF template and Markdown export over an object's
      notes.
  - Markdown: `GET /api/objects/{register}/{schema}/{id}/notes-journal` downloads `NoteJournalExporter`'s sheet of every note the caller may list (the note list's visibility filter), oldest first, with author, time and who locked it when.
  - PDF: the same route with `?format=pdf` renders `NoteJournalExporter::table()` (time, author, lock, note; bodies whole, not cut) through the PDF export format's `ExportService::renderTableToPdf()`; 501 without an office server, 400 over the PDF row cap.

## 4. Tests

- [x] 4.1 Unit tests for sanitising, the lock guard and the export order.
  - Done 5 Dec 2026 (or-05): the leaf's sanitised render is pinned in nextcloud-vue `tests/components/CnNoteBodyMarkdown.spec.js` ('renders a heading as a heading and a script tag as text', an unsafe link stays text), beside the lock guard and export-order tests listed below.
  - Export order: `NoteJournalExporterTest`, `NotesControllerJournalTest`, `NotesControllerJournalPdfTest`, `RowsPdfSectionTest`. The lock guard was covered with 2.x.
  - Sanitising where this repository renders a note: `NoteJournalExporterTest::testAScriptInANoteIsEscapedOnThePdfJournalSheet` (a heading stays its text, a script tag is escaped). The leaf's own sanitised render waits on 1.1 in `@conduction/nextcloud-vue`.
- [x] 4.2 `tests/e2e/ci/notes-leaf-lock.spec.ts`: write a note with a
      heading, lock it, see the edit control gone and the lock badge.
  - Done 5 Dec 2026 (or-05): green against a live Nextcloud 34 + PostgreSQL 16 with OpenRegister main (nextcloud-vue 2.312.0-dev.15, which carries #2850). The record opens on the integrations surface; the note's `# Besluit` renders as a heading, the Lock note action locks it, the lock line shows, the API reads `locked: true`, and edit, delete and lock are gone from the note's menu.
