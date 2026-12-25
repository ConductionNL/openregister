# Screens

Two screens. Both are OpenRegister pages, no `/settings/user/...` page, no inner scrollbars, full-width tables.

## 1. Query page: `/apps/openregister/sparql`

Who: any authenticated user who may read at least one register. Administrators see the same page.

Decision: bundle `@zazuko/yasgui` 4.6.2 (MIT, maintained fork under the rdfjs organisation; the original TriplyDB repository is archived, last push April 2026). Yasqe is the editor, Yasr the result view. Both are wrapped in one Vue page and themed through the app's CSS variables. Rejected: an own CodeMirror editor (a month for a worse result) and `@sib-swiss/sparql-editor` 0.2.15 (MIT, younger, fewer result views).

Layout, top to bottom, inside the app content area:

1. **Header row.** Page title "SPARQL". Right: dataset selector (`NcSelect`, `inputLabel` "Dataset", options "All registers" plus one per visible register), "Saved queries" (`NcActions` menu listing the user's `SparqlQuery` objects, "Save as..." at the bottom), "Run" (`NcButton` primary, shortcut Ctrl+Enter shown in the tooltip).
2. **Editor.** Yasqe, full width, auto-growing to its content between 8 and 30 lines, SPARQL highlighting, prefix completion from the contexts of the visible registers. The first open shows a starter query: `SELECT ?type (COUNT(?s) AS ?n) WHERE { ?s a ?type } GROUP BY ?type ORDER BY DESC(?n)`.
3. **Notice strip** (only when needed). A `NcNoteCard`: parse errors read "Line 3, column 12: expected object" and the editor marks the spot; limit refusals read "Result capped at 10,000 rows" with an inline action "Run with partial result"; timeouts read "The query took longer than 10 seconds. Add a FILTER or a LIMIT."
4. **Result pane.** Yasr with tabs "Table", "Response" and, for CONSTRUCT and DESCRIBE, "Turtle". The table uses the full width, paginates client-side at 50 rows, lets the user sort a column, and shows "1,204 rows in 0.3 s" with a "truncated" badge when `or:truncated` is set. Object IRIs of visible objects are links to the object page. Right of the row count: "Download" (`NcActions`: the media types valid for the query form).
5. **Empty state** before the first run: "Write a query and press Run. Results show here." with a link to the documentation page.

States: loading (Run disabled, spinner in the button), error (notice strip), empty result ("No results"), truncated (badge), anonymous switched off does not apply (the page needs a session).

URL: the query and dataset live in the fragment (`#query=…&dataset=bag`) so a link restores the editor without running.

Accessibility: every control reachable by Tab in reading order; Ctrl+Enter runs; the result table has a caption with the row count; axe passes with no serious or critical finding; dark mode through tokens only.

## 2. Admin settings: "SPARQL" section on the OpenRegister admin page

Who: administrators, through `#[AuthorizedAdminSetting]`.

Layout:

1. **Switches.** "Allow anonymous queries" (on by default, help text: "Unauthenticated clients see published data only, limited to 30 queries a minute").
2. **Limits**, each an `NcInputField` with its range in the help text: timeout in seconds (1 to 60, default 10), maximum rows (100 to 100,000, default 10,000), maximum triples for CONSTRUCT (1,000 to 1,000,000, default 100,000), maximum triple patterns (4 to 128, default 32), path depth (1 to 32, default 8), concurrent queries per user (1 to 8, default 2).
3. **Index health.** A full-width table: register, schemas, indexed graphs, stale graphs, excluded (toggle), last indexed. Below: total rows and approximate size of the triple table, index state ("current" or "rebuilding"), and a "Rebuild index" button (queues `TripleReindexJob`, confirms with the estimated count). Excluding a register asks for confirmation and states that its data leaves the index.
4. **Endpoint.** Read-only: the endpoint URL, the service description URL and the VoID URL with copy buttons, for registration in a DCAT catalogue.

No separate page. The section lives next to the existing OpenRegister admin sections.
