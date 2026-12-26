# Screens

No boards are drawn for this change. Every screen below extends an existing board on identity.conduction.nl/screens and follows its frame; the build lane draws nothing new.

## Schema page: Shapes tab (extends `openregister/OrSchema`)

A new tab "Shapes" after "Rules" on `SchemaDetails.vue`.

- Header row: the mode as a segmented control "Off · Warn · Enforce" with one line under it: "Off: shapes are kept but not checked. Warn: every write is checked and the result is shown on the object. Enforce: a violation refuses the write." Switching to Enforce shows a confirm: "Existing objects are checked now and listed under Invalid. Nothing stored is changed. Writes that violate the shapes are refused from now on." Beside it the existing "Hard validation" switch moves into the same row so both validators sit together.
- Options: "Related objects in the check" (0, 1, 2 with a cost note on 2), "SPARQL rules without an engine" (Report · Fail), "Closed shape in the export" (switch).
- Table of attached shapes: title, source (Imported, Uploaded, Provider name, Generated), version, shapes count, fetched at, licence, actions "Download", "Refresh" (only with a URL), "Remove". Empty state: "No shapes attached. The generated shape of this schema is always served at /api/shapes/{register}/{schema}." with a button "Attach shapes".
- Below the table a read-only preview "Generated shape" (Turtle, collapsed) with "Copy URL".
- Last audit run: "Checked 1,210 objects on 25 Dec 2026, 1,204 conform, 6 violations, 12 warnings" with "Run again" (administrators) and "Open in Data quality" linking to the schema's Data quality page with the run's failures.
- State "Preparing shapes" with a spinner while the queued attach job runs on a large file, then "Checking existing objects" with progress while the bulk run started by the switch runs.
- A schema imported from GGM before shapes existed shows a banner "Attach the GGM v3.0.0 shapes" with a "Check first" button that starts the whole-table dry run and shows its progress and count, then the buttons "Continue and accept invalid objects" (enforce), "Attach in warn" and "Not now".

## Attach shapes dialog (`src/modals/schema/AttachShapes.vue`, extends the upload dialog frame of `openregister/OrSchemaImport`)

Three tabs: "Upload" (drop or paste Turtle or JSON-LD), "URL" (one field; fetched server-side), "Provider" (provider select, reference search as in the import wizard). A title field, prefilled from the file. Primary button "Attach". Errors in the dialog: parse error with line and column, "No shape targets this schema's class (https://…). The file targets: …", "Too large".

## Object sidebar: validation report (`src/sidebars/object/ValidationReport.vue`, extends `openregister/OrObject`)

A "Validation" panel in the object sidebar, shown when the schema's mode is not Off or the object carries a report.

- Summary line: "Conforms" with a check, or "3 violations, 1 warning".
- Grouped list by severity, each row: property, message in the user's language, the value (or "withheld"), the shape name on hover.
- Footer: "Checked 25 Dec 2026 10:00 against shapes 3f9a…" and a button "Check now" (runs the on-demand route and refreshes the panel).
- On a refused write the same list appears in the existing error toast and in the form, under the property, as JSON Schema errors do today. Entries with severity warning or info are shown in the form as hints, never as blocking.

## Import wizard preview (extends `openregister/OrSchemaImport`, step 3)

- Per property row, the constraint chips gain a tag "shape" for every constraint kept as an attached shape rather than mapped to JSON Schema (for example "sh:xone · shape", "sh:hasValue · shape").
- A new summary line above the table: "12 constraints become schema rules, 5 stay as a shape and are checked by SHACL (mode: Enforce)." with a link to the mode explanation.
- The GGM preset shows "Shapes from Linked Data-shapes.ttl v3.0.0 will be attached, mode Enforce" as a checked row that can be turned off, with a mode choice Enforce (default) or Warn.
- When the target schema already holds objects, the step starts the whole-table dry run as a job and shows a progress bar "Checking 1,210 existing objects…", then the result: "1,204 of 1,210 objects conform. 6 would be invalid (postcode: sh:pattern 4, ligtAan: sh:class 2)." with the first violating objects linked.
- Below the result, three choices: **"Continue and accept invalid objects"** (default, primary; the invalid objects stay stored and are listed under Data quality), "Attach in warn", "Do not attach". The primary button's confirm text repeats the number.

## Data quality page (existing, `/quality`)

No new screen. The `shacl` rule feeds the existing KPI cards, the score histogram and the "Lowest-quality objects" list, so accepted invalid objects appear there with status Poor. The audit "SHACL shapes of <schema>" appears in the audits list with its runs; a run's failures list names each object and "sh:…" rules it failed, exportable as CSV, with "Open" landing on the object form with the report. The object sidebar's Validation panel is the per-object detail.
