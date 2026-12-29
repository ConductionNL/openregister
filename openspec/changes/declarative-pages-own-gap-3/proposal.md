# The deleted-items and AVG pages are manifest config

## Why

Ruben decided on 29 Dec 2026 that every page in every Conduction app becomes manifest config over shared nc-vue widgets. Two OpenRegister pages are still routed `type: "custom"` pages, each with a gap in the shared pages:

- `deleted` on `/deleted` (`DeletedIndex`, 919 lines) is the recycle bin. It lists soft-deleted objects across registers through `GET /api/deleted` (the `deleted` store), shows each object's purge date, and offers restore, restore-with-related (`RestoreWithRelatedModal`, after `previewRestore`) and permanent delete, per row and in bulk (`restoreMultiple`, `permanentlyDeleteMultiple`). No shared index source reads soft-deleted objects, so a manifest index page cannot list them.
- `avg` on `/avg` (`AvgIndex`, 2,406 lines) is the GDPR processing register. It has five tabs (Activities, Accountability, DSAR, Cases, Compliance) over `/api/avg/*` and `/api/gdpr/cases/*` (the `avg` store), each a table with its own actions. The shared pages have no page that composes index widgets into tabs, and no source for the processing-activities register across registers.

## What changes

- **Deleted list: mostly existing nc-vue.** The index page's endpoint source (`entitySource: "endpoint"`, `sourceConfig.url: "/apps/openregister/api/v1/deleted"`, rows at `results`, total at `total`) already lists the soft-deleted objects. A row action of `type: "api-call"` already posts to `/api/deleted/{objectId}/restore`. Restore with related is an `open-modal` row action on `CnActionDialog` whose `confirm.request` posts the restore. **The nc-vue gap is narrow:** an `api-call` (or `CnActionDialog` request) can only POST or PUT, and permanent delete is `DELETE /api/deleted/{id}`. On top of that, an endpoint-sourced list has no bulk actions, and the bulk routes are `POST /api/deleted/restore` and the multi-delete. The nc-vue PR adds `method: "DELETE"` and bulk `api-call` actions on an endpoint list. A restore preview inside the confirm dialog is a nice-to-have, not a blocker.
- **nc-vue, tabbed index composition and a processing-activities source.** A page type, or an index page option, that shows several index widgets as tabs, each tab declaring its own source and columns. An index source `processingActivities` over `/api/avg/processing-activities`, with create, edit and delete through the same endpoint. The Accountability, DSAR, Cases and Compliance tabs each name the source or registered widget they mount.
- **`deleted`** becomes `type: "index"` over the endpoint source on `/api/deleted`, with restore and purge as row and bulk actions.
- **`avg`** becomes the tabbed page, with one tab per current tab. A tab whose content does not fit an index (the accountability document, the DSAR search) mounts a registered `kind: "widget"` cut from `AvgIndex`.
- **Removal.** `DeletedIndex`, `AvgIndex` and their CSS go, or are reduced to the widgets a tab mounts. Their registry entries and specs are updated.

## What does not change

Every function both pages offer today stays reachable on the same route, with the same rights check: listing, restoring (one, many, with related objects), permanently deleting, the purge date, and every AVG tab with its actions, including the portability and accountability downloads. The API endpoints do not change.

## Out of scope

The other `type: "custom"` pages from the same audit (#21665, #21666, #21668).
