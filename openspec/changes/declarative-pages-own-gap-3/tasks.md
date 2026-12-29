# Tasks: declarative-pages-own-gap-3

- [x] 1.1 Write this OpenSpec change.
- [ ] 1.2 nc-vue: `method: "DELETE"` on `api-call` row actions and bulk `api-call` actions on an endpoint-sourced index (the list itself and the restore row action already exist), in ConductionNL/nextcloud-vue, PR into `development`.
- [ ] 1.3 nc-vue: tabbed composition of index widgets and a `processingActivities` source, in ConductionNL/nextcloud-vue, PR into `development`.
- [ ] 1.4 `deleted`: declare as index over the endpoint source on `/api/deleted` with restore and purge row and bulk actions.
- [ ] 1.5 `avg`: declare as the tabbed page; cut the Accountability, DSAR, Cases and Compliance content that is not an index into registered widgets.
- [ ] 1.6 Delete `DeletedIndex`, `AvgIndex` and their CSS, or reduce them to the widgets a tab mounts; update registry entries and specs.
- [ ] 1.7 Tests: manifest assertions for both pages, unit tests for the new widgets, a Playwright check per page; screenshots in the PR.
