# openregister-app-manifest Delta: declarative-pages-own-gap-2-tables

## ADDED Requirements

### Requirement: The tables page is an index page with a source picker

The manifest SHALL declare the page `tables` on `/tables` as `type: "index"` with `config.sourcePicker: true` and the view modes table, cards, board, calendar, tree, map and gallery. `SearchIndex` SHALL NOT be a routed page component. Every function listed in this change's design.md SHALL stay reachable from the page, with the same rights check.

#### Scenario: The tables page is an index page
- **GIVEN** the page `tables` on `/tables`
- **WHEN** it loads
- **THEN** the manifest declares it as an index page (CnIndexPage) with the register and schema picker and its view modes (table, cards, board, calendar, tree, map, gallery)
- **AND** `SearchIndex` is no longer a routed `type: "custom"` page

#### Scenario: Every function stays reachable
- **GIVEN** any function the `tables` page offers today, as listed in design.md
- **WHEN** the new page is live
- **THEN** it is still reachable from the page, with the same rights check
