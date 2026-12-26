---
status: proposed
---

# sparql-query-ui Specification

## Purpose

Write a query, run it, read the answer, save it, and run an update with a confirmation. One page in OpenRegister at `/sparql`, built on the maintained Yasgui fork (`@zazuko/yasgui`, MIT), themed with the app's design tokens, usable by every user who may read at least one register. See `screens.md`.

## ADDED Requirements

### Requirement: The query page MUST let any authenticated user write and run a query against the endpoint (REQ-SQU-001)

`/sparql` MUST render an editor with SPARQL syntax highlighting, autocompletion of the prefixes of the visible registers' contexts, a dataset selector (all registers, or one), a "Run" action (also Ctrl+Enter), and a result pane that renders SELECT and ASK results as a table and CONSTRUCT and DESCRIBE results as Turtle. The page MUST call `/api/sparql`, `/api/sparql/{register}` or `/api/sparql/update` as the session user and MUST NOT carry any other data path.

#### Scenario: Run a query
- GIVEN user `jan` on `/sparql`
- WHEN he types `SELECT ?s WHERE { ?s a ?t } LIMIT 10` and presses Ctrl+Enter
- THEN the result pane shows a table with up to 10 rows, the row count and the duration
- @e2e {tests/e2e/ci/sparql-page.spec.ts: run a query, assert the table}

#### Scenario: Dataset selector scopes the query
- GIVEN registers `bag` and `vergunningen`
- WHEN `jan` selects `bag` and runs `SELECT DISTINCT ?t WHERE { ?s a ?t }`
- THEN only types of `bag` appear
- @e2e {sparql-page.spec.ts: select a register, assert the types}

#### Scenario: Prefixes are offered
- GIVEN schema `persoon` mapped to `https://schema.org/`
- WHEN `jan` types `PREFIX sch` in the editor
- THEN `schema: <https://schema.org/>` is offered for completion
- @e2e {sparql-page.spec.ts: autocompletion popup}

### Requirement: Errors and limits MUST be shown in place (REQ-SQU-002)

A `malformed_query` MUST be shown at its line and column in the editor. Every other refusal MUST be shown above the result pane with the `code` and the message, and `query_too_complex`, `result_cap_exceeded` and `query_timeout` MUST name the limit and offer "Run with partial result" where the server allows it.

#### Scenario: Parse error at the line
- GIVEN the query `SELECT ?s WHERE { ?s ?p }`
- WHEN `jan` runs it
- THEN the editor marks line 1 and the message reads "expected object"
- @e2e {sparql-page.spec.ts: parse error marker}

#### Scenario: Row cap offers partial run
- GIVEN a query that exceeds the row cap
- WHEN `jan` runs it
- THEN the notice names the cap and offers "Run with partial result", which reruns with `Prefer: return=partial` and shows a "truncated" badge
- @e2e {sparql-page.spec.ts: partial result}

### Requirement: Results MUST be downloadable and queries shareable (REQ-SQU-003)

The result pane MUST offer download in every media type of `sparql-query-protocol` for the query form. The page MUST encode the current query and dataset in the URL fragment so a link reproduces the editor state without running it. Thing IRIs in results MUST link to the object's page in OpenRegister when the object is visible.

#### Scenario: Download CSV
- GIVEN a SELECT result
- WHEN `jan` picks "Download as CSV"
- THEN a `text/csv` file with the result is downloaded
- @e2e {sparql-page.spec.ts: download}

#### Scenario: Share link
- GIVEN a query in the editor
- WHEN `jan` copies the page URL and opens it in a new tab
- THEN the editor holds the same query and dataset and no query has run
- @e2e {sparql-page.spec.ts: fragment restore}

#### Scenario: IRI links to the object
- GIVEN a result row with the thing IRI of a visible object
- WHEN `jan` clicks it
- THEN the object's detail page opens
- @e2e {sparql-page.spec.ts: link}

### Requirement: The page MUST follow the app's theming and accessibility rules (REQ-SQU-004)

The editor and result pane MUST use the app's CSS variables (no hardcoded colours), MUST render in dark mode, MUST be fully keyboard operable, and MUST pass axe with no serious or critical finding. The result table MUST use the full width and MUST NOT add an inner scrollbar beyond the browser's.

#### Scenario: Dark mode
- GIVEN Nextcloud in dark theme
- WHEN `/sparql` is opened
- THEN editor and results use dark tokens with no light panels
- @e2e {sparql-page.spec.ts: dark mode screenshot compared to baseline}

#### Scenario: Keyboard only
- GIVEN a keyboard user
- WHEN they tab through the page
- THEN editor, dataset selector, Run, result tabs and download are reachable in order and operable
- @e2e {sparql-page.spec.ts: keyboard traversal plus axe scan}

### Requirement: Saved queries MUST be per user and MUST be stored as OpenRegister objects (REQ-SQU-005)

A user MUST be able to save the current query with a name, list their saved queries and load one. Saved queries MUST be objects of a shipped `SparqlQuery` schema in the app's own register with owner-only RBAC, not a custom table.

#### Scenario: Save and load
- GIVEN a query in the editor
- WHEN `jan` saves it as "Panden voor 1950" and reloads the page
- THEN "Panden voor 1950" is in the saved list and loading it restores the query and dataset
- @e2e {sparql-page.spec.ts: save and load}

#### Scenario: Saved queries are private
- GIVEN `jan` saved a query
- WHEN `els` opens `/sparql`
- THEN her saved list does not contain it
- @e2e exclude {RBAC on the shipped schema; PHPUnit}

### Requirement: An update MUST be confirmed before it runs and its outcome MUST be listed (REQ-SQU-006)

When the editor holds an Update, "Run" MUST become "Run update" and MUST open a confirmation dialog (its own component under `src/dialogs/`) that names the register graph and the operation types. On confirmation the page MUST post to `/api/sparql/update` with `requesttoken` and MUST show the `created`, `updated` and `deleted` IRIs as links. A refusal MUST be shown with its code and the offending IRI.

#### Scenario: Confirm and run
- GIVEN `INSERT DATA { GRAPH <…/api/ld/bag> { _:p a ggm:Pand ; ggm:bouwjaar 1950 } }` in the editor
- WHEN `jan` presses "Run update" and confirms
- THEN the outcome lists one IRI under "Created" that links to the new object
- @e2e {sparql-page.spec.ts: run an update}

#### Scenario: Cancel
- GIVEN the same update
- WHEN `jan` cancels the dialog
- THEN no request is sent
- @e2e {sparql-page.spec.ts: cancel update}
