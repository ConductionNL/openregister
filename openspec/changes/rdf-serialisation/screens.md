# Screens: RDF serialisation and RDF data ingest

No new page. Three additions inside screens that exist. Boards for the two dialogs live on identity.conduction.nl/screens as amendments to the existing `openregister/OrExport` and `openregister/OrRecordImport` boards; the schema panel amends `openregister/OrSchema`. The design-system PR is the hand-off; the lanes build to the amended boards.

## 1. Export dialog: RDF formats

Where: the export dialog opened from an object list (signed in).

- The format picker gains four entries after JSON: **Turtle** (`.ttl`), **N-Triples** (`.nt`), **N-Quads** (`.nq`), **TriG** (`.trig`).
- One help line under the picker changes with the choice. Turtle: "Readable linked data, one file per export." N-Triples: "One triple per line, easy to stream and diff." N-Quads: "Like N-Triples, with the register as graph name." TriG: "Like Turtle, with the register as graph name."
- Nothing else in the dialog changes. The filters chosen for the list apply to the export as they do for CSV.

## 2. Record import wizard: RDF files and the report

Where: the record import wizard of a register or schema.

- Step 1 (file): the drop target and the picker accept `.ttl`, `.nt`, `.nq`, `.trig`, `.jsonld`, `.rdf` beside CSV and spreadsheets. A URL field is offered beside the file ("Or fetch from a URL") for RDF only.
- Step 2 (mapping) is skipped for RDF. One sentence explains why: "Linked data carries its own mapping. The schema's vocabulary decides where each value lands."
- Step 3 (dry run) shows the report:
  - a count strip: subjects, created, updated, skipped, failed, dropped values;
  - a table per non-empty list (created, updated, skipped, failed) with subject, schema and the reason or error;
  - an expandable "Dropped values" table with subject, predicate, value and reason, collapsed by default when empty, open when not;
  - two switches: "Refuse the import when a value would be dropped" (`strict`) and "Create related objects found in the file" (`createRelated`); a language select when the file carries several languages (`language`).
- Step 4 (import): "Import" writes what the dry run showed. When any subject failed the result screen says "12 of 13 imported" with the failed table, never a bare success.
- Files over 8 MiB show "This file runs in the background. You can close this window." and the progress bar polls the progress route.

## 3. Schema page: linked data panel

Where: the schema detail page, a collapsible panel after "Properties".

- Title: "Linked data".
- Rows: **Class IRI** (monospace, copy button); **Vocabulary** (link, opens Turtle in a new tab); **Shapes** (link, shown only when the shapes route exists); **Example** (a `curl` line fetching one object as Turtle, copy button).
- One sentence on top: "Every object of this schema is available as linked data at its own address."
- No settings live here. The `jsonld` mapping stays where it is edited today (schema configuration).

## Accessibility

Copy buttons have a visible label on focus and announce "Copied". Tables carry column headers. The count strip reads as a list. Help lines are associated to the picker with `aria-describedby`. Nothing depends on colour alone: failed rows carry an icon and the word.
