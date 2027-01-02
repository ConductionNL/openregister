# openregister-app-manifest Delta: declarative-pages-own-gap-2

## ADDED Requirements

### Requirement: The tables and files pages are shared page types

The manifest SHALL declare the page `tables` on `/tables` as `type: "index"` with `config.sourcePicker: true`, rendered by CnIndexPage with the reader's register and schema pick, its table, cards, board, calendar, tree, map and gallery views, and a saved view opening in the presentation it was saved with. It SHALL declare the page `files` on `/files` as `type: "files"`, rendered by CnFilesPage. Neither page SHALL be a `type: "custom"` entry. `SearchIndex` and `FilesIndex` SHALL NOT be routed page components. Every function either page offers today SHALL stay reachable from the page, with the same rights check. These two pages are exceptions to REQ-OR-MAN-003, which otherwise declares every OpenRegister page as `type: "custom"`.

#### Scenario: The tables page is an index page
- **GIVEN** the page `tables` on `/tables`
- **WHEN** it loads
- **THEN** the manifest declares it as an index page (CnIndexPage) with the register and schema picker and its view modes, and `SearchIndex` is no longer a routed `type: "custom"` page

#### Scenario: The files page is a files page
- **GIVEN** the page `files` on `/files`
- **WHEN** it loads
- **THEN** the manifest declares it as a files page (CnFilesPage), and `FilesIndex` is no longer a routed `type: "custom"` page

#### Scenario: Every function stays reachable
- **GIVEN** any function one of these pages offers today: on `tables` the register and schema choice, the table, cards, board, calendar, tree, map and gallery views, a saved view's presentation, edit, copy, delete, change status, merge, migrate, validate, calculate, save as template, export and show on map; on `files` the extraction status columns, retry of a failed extraction, the extraction error view and share by link
- **WHEN** the new page is live
- **THEN** it is still reachable from the page, with the same rights check

#### Scenario: A record that does not exist or may not be seen
- **GIVEN** a record id that does not exist or that the reader may not see
- **WHEN** a detail page reached from these pages loads
- **THEN** the shared not-found state renders
