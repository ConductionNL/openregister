# Tasks: a-timeline-entry-for-named-groups-only

## 1. Storage and write

- [ ] 1.1 `audienceGroups` on a note (stored with `visibility` in the comment's reference metadata) and on a `TimelineEntry` (a JSON column, migration); empty by default.
  - TimelineEntry built (3 Dec 2026): `audience_groups` TEXT (`Version1Date20261203070000`), stored as `,a,b,` so a reader's group is matched in the statement on every database (not JSON: no portable JSON containment); `audienceGroupList()` / `setAudienceGroupList()`; `audienceGroups` in the API answer. An entry for named groups is written as the record alone: `TimelineWriteService::write` makes no note for it (a note would be listed to every internal reader of the notes), no mention and no reference. The note half is open: `NotesController::create` refuses `audienceGroups` with 400 until the notes list filters on it.
- [x] 1.2 Refuse `audienceGroups` with `visibility: public` (400); `update` guard on setting it; audit entry on a change.
  - 400 on public, malformed groups (not a list, empty, over 64 characters, a comma) and on an instance without the group manager; the timeline write path answers 403 unless the caller may manage the object (`TimelineVisibilityService::mayManage`, as setting visibility). No path changes the groups of a stored entry, so there is no change to audit; an app writing through `TimelineEntryService::record` (a listener, as the system) sets them at creation only.

## 2. Read paths

- [ ] 2.1 One reader-aware filter in `TimelineVisibilityService` (the reader's groups against the entry's), applied wherever `filterRows` runs today and on the internal reads that skip it: `NoteService` list and show, the `ActivityProvider` merged feed, exports, search, and the counts behind tab badges.
  - Timeline entries built (3 Dec 2026): `TimelineAudience` (reader's groups from the session; admin is not membership; no session reads nothing restricted) and `TimelineEntryMapper::whereAudienceAllows`, part of the statement in `findForObject`, `searchEntries` and `findOpenFollowUps`, so a page and its count never include an entry the reader may not read; `TimelineEntryService::get` answers null (404) outside the groups, so show, source, pin, close and withdraw refuse too; the unified search and `/timeline/search` pass the reader's groups. The mapper's default is no groups, so a caller that passes none reads no restricted entry. Notes, the ActivityProvider feed and note exports never hold such an entry (no note is written for it). Open: the note half, with 1.1.
- [ ] 2.2 Notifications about an entry go only to members of its groups.
  - For now none go out: an entry for named groups applies no mentions (TimelineWriteService). Delivering a mention to the members among those named is open.

## 3. Tests

- [x] 3.1 Unit tests: the filter per read path, the admin-is-not-a-member rule, the 400 and the guard.
  - `tests/Unit/Service/Timeline/TimelineAudienceTest.php` (9), `TimelineWriteServiceTest::testAnEntryForNamedGroupsWritesNoNoteNoMentionAndNoReference`, the A26 mapper golden re-recorded with the predicate. Live (NC 34 + PostgreSQL 16, this branch over main 3048a20d): custodian `vtrouw` (vertrouwenspersonen, admin) writes an entry for vertrouwenspersonen; she lists 2 entries, reads it (200) and finds it in `/timeline/search`; handler `rbos` (admin) and `admin` list 1, get 404 on it and 0 search hits; public plus groups 400; a note with audienceGroups 400.
- [ ] 3.2 `tests/e2e/ci/timeline-group-audience.spec.ts`: a custodian and a handler read the same case.
