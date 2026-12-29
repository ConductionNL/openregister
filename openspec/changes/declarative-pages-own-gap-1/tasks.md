# Tasks: declarative-pages-own-gap-1

- [x] 1.1 Write this OpenSpec change.
- [x] 1.2 nc-vue: register and schema chosen at runtime on the index page (`@route.<param>` remount and source picker), ConductionNL/nextcloud-vue#3799 into `development`.
- [ ] 1.3 nc-vue: organisation status and quota column widgets and the active-organisation switch as a row action, PR into `development`.
- [ ] 1.4 `objects`: declare as index on `/objects/:register?/:schema?` with `@route` register and schema; `objectDetail` as its detail page.
- [ ] 1.5 `organisation`: declare as index over the organisations source with the new columns, the switch and the banner.
- [ ] 1.6 Delete `ObjectsIndex`, `OrganisationsIndex` and their CSS, or reduce them to the widget a page mounts; update registry entries and specs.
- [ ] 1.7 Tests: manifest assertions for both pages, unit tests for the new widgets, a Playwright check per page; screenshots in the PR.
