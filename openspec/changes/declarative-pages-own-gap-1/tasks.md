# Tasks: declarative-pages-own-gap-1

- [x] 1.1 Write this OpenSpec change.
- [x] 1.2 nc-vue: register and schema chosen at runtime on the index page (`@route.<param>` remount and source picker), ConductionNL/nextcloud-vue#3799 into `development`.
- [x] 1.3 nc-vue organisation columns: nothing to build. App cell widgets (`cellWidgets`), the built-in `badge` and registry-filled `below-header` slots already exist.
- [ ] 1.4 `objects`: declare as index on `/objects/:register?/:schema?` with `@route` register and schema; `objectDetail` as its detail page.
- [ ] 1.5 `organisation`: register a quota cell widget and an active-organisation banner, and declare the page as index over the organisations source with `status` (`badge`) and `quota` columns, the switch as a row action and the banner in `below-header`.
- [ ] 1.6 Delete `ObjectsIndex`, `OrganisationsIndex` and their CSS, or reduce them to the widget a page mounts; update registry entries and specs.
- [ ] 1.7 Tests: manifest assertions for both pages, unit tests for the new widgets, a Playwright check per page; screenshots in the PR.
