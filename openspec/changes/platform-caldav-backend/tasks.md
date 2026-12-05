# Tasks: platform-caldav-backend

- [x] 1.1 Calendars per calendar-enabled schema and per saved view, exposed through the platform calendar provider (D-3).
- [x] 1.2 Built from the same event generator as the subscribable feed (D-1).
- [x] 1.3 Declared date kinds, alarm offsets and the term engine's working-day date carried through.
- [x] 1.4 Read-only: a client write is refused, not accepted and overwritten (D-2).
- [x] 1.5 Per-principal resolution through the object access path, deny included.
- [x] 1.6 A schema declaring no date kinds keeps today's virtual calendar, with a regression test (D-4).
- [ ] 2.1 `tests/e2e/ci/platform-caldav.spec.ts`: a declared deadline visible in the Calendar app, matching the feed.
  - 2026-12-05 (or-x2), live on Nextcloud 34 + PostgreSQL 16, main 49b2d993: a schema declaring `beslistermijn` (deadline, alarm 3 days) and one object. Both the subscribable feed and the platform calendar were EMPTY: `ObjectCalendarFeedService::listObjects()` searched with `@self.schema` alone, which on magic tables resolves no table (`searchObjects() called without register/schema context`). Fixed here: the schema goes as a one-item list through `searchObjectsPaginated()`, the multi-schema search that finds the owning register (as `ObjectTeamResourceProvider` does). The feed now carries the deadline as an all-day event on its date with `TRIGGER;RELATED=START:-P3D`.
  - Still blocked: over CalDAV the calendar `app-generated--dav-wrapper--openregister-schema-<id>` is listed but a REPORT fails. Nextcloud's `AppCalendar::getChildren()` reads `search('')` results as Sabre components (`$object['UID']`, `new VCalendar($children)`), while our `ICalendar::search()` returns the array rows `Manager::search()` expects (`Undefined array key "UID"`, then "The first argument must either be a \Sabre\VObject\Node or a string"). So the Calendar app cannot show it yet. The e2e is not written until the calendar answers over CalDAV; the Calendar app itself is also not in the release tarball.
- [x] 2.2 Unit tests: the shared generator's agreement, the refused client write, the per-principal split, the saved-view calendar.
- [x] 2.3 `openspec validate platform-caldav-backend --strict`. (or-07, 5 Dec: "Change 'platform-caldav-backend' is valid".)
- [x] 3.1 (or-07, 5 Dec: COORDINATOR-QUEUE.md NOTE) Hand over to the dossiq lane: the dates are already declared for the feed and nothing more is needed.
- [x] 3.2 (or-07, 5 Dec: COORDINATOR-QUEUE.md NOTE) Tell the D11 lane that writing back waits on `calendar-change-recomputes-timers`.
