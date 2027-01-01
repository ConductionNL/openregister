# Design: declarative-pages-own-gap-2-tables

## Function inventory

Every function `SearchIndex` offers today, and where it lives after the change. "Declared" means a manifest key the shared page reads; "check" means the key is to be confirmed against CnIndexPage on the nc-vue release this change pins, before `SearchIndex` is removed.

| Function today (`SearchIndex`) | After the change |
| --- | --- |
| Register and schema choice | `config.sourcePicker: true` (CnIndexSourcePage), pick kept in `?register=&schema=` |
| Table, cards, calendar, board (kanban) views | CnIndexPage view modes, declared |
| Map view and "show on map" area filter (`openMap`, `handleMapArea`) | CnIndexPage `map` view mode; area filter: check |
| Gallery view and cover choice (`requestGalleryCover`) | CnIndexPage `gallery` view mode; cover choice: check |
| Tree view | CnIndexPage `tree` view mode |
| Saved views and lenses (`personalLenses`, `handleLensChange`, `handleSessionPresentation`) | CnIndexPage lenses and the saved-view presentation dialog |
| Content search toggle (`@contentSearch`) | CnIndexPage `searchInFiles`, declared |
| Sort, column filter, quick filter, paging, page size | CnIndexPage built-ins |
| Inline cell edit (`handleCellSaved`) | gap: CnIndexPage has quick edit (`quickEditFields`, a form) but no in-cell edit of the fields the schema marks inline-editable |
| Bulk edit "Change a field" (`bulkEdit`) | gap: CnIndexPage reads a fixed `bulkEdit.fields`; SearchIndex derives the fields from the picked schema (`bulkEditConfig`), which a static manifest cannot list |
| Add object | CnIndexPage add action |
| Row: open, edit, copy, delete | CnIndexPage row actions (`showEditAction`, `showCopyAction`, `showDeleteAction`) |
| Row: merge, save as template | declared row actions, handlers `mergeObjectRow` and `saveObjectRowAsTemplate` (`src/handlers/objectListActions.js`) |
| Mass: delete, copy, export (formats), import | CnIndexPage mass actions |
| Mass: validate, migrate | declared bulk actions, handlers `validateSelectedObjects` and `migrateSelectedObjects` |
| Mass: change status | `bulkTransitions: true`, declared |
| Mass: recompute | to do: a handler like the other bulk actions (`handleMassRecompute` calls the recompute API, then refetches) |
| Kanban load-more, move, move refused | CnObjectKanban inside CnIndexPage `board` mode |
| Calendar range change | CnObjectCalendar inside CnIndexPage `calendar` mode |
| Update rights request (`requestUpdateRights`) | check |
| Jobs link (`jobsHref`) | CnIndexPage `jobsHref` |

Rights: each action keeps today's check. The mass and row actions read the object permissions the object API returns, as `SearchIndex` does now; no check moves into the client.

## Decision

An `index` page, not a `search` page, as `declarative-pages-own-gap-2` design.md (gap 2) decided: CnIndexPage already has every view mode and bulk action this page uses, and CnSearchPage would change behaviour.
