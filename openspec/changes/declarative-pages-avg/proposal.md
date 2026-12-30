# The AVG page is manifest config

## Why

Ruben decided on 29 Dec 2026 that every page in every Conduction app becomes manifest config over shared nc-vue widgets. `avg` on `/avg` (`AvgIndex`, about 2,400 lines) is the GDPR processing register and still a routed `type: "custom"` page. It has five tabs (Activities, Accountability, DSAR, Cases, Compliance) over `/api/avg/*` and `/api/gdpr/cases/*` (the `avg` store), each a table with its own actions. The shared pages have no page that composes index widgets into tabs, and no source for the processing-activities register across registers.

This change was split from `declarative-pages-own-gap-3` (story #21667), which now covers the `deleted` page only.

## What changes

- **nc-vue, tabbed index composition and a processing-activities source.** A page type, or an index page option, that shows several index widgets as tabs, each tab declaring its own source and columns. An index source `processingActivities` over `/api/avg/processing-activities`, with create, edit and delete through the same endpoint. The Accountability, DSAR, Cases and Compliance tabs each name the source or registered widget they mount.
- **`avg`** becomes the tabbed page, with one tab per current tab. A tab whose content does not fit an index (the accountability document, the DSAR search) mounts a registered `kind: "widget"` cut from `AvgIndex`.
- **Removal.** `AvgIndex` and its CSS go, or are reduced to the widgets a tab mounts. Its registry entry and specs are updated.

## What does not change

Every AVG tab with its actions stays reachable on the same route, with the same rights check, including the portability and accountability downloads. The API endpoints do not change.
