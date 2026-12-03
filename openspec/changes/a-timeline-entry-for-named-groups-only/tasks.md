# Tasks: a-timeline-entry-for-named-groups-only

## 1. Storage and write

- [ ] 1.1 `audienceGroups` on a note (stored with `visibility` in the comment's reference metadata) and on a `TimelineEntry` (a JSON column, migration); empty by default.
- [ ] 1.2 Refuse `audienceGroups` with `visibility: public` (400); `update` guard on setting it; audit entry on a change.

## 2. Read paths

- [ ] 2.1 One reader-aware filter in `TimelineVisibilityService` (the reader's groups against the entry's), applied wherever `filterRows` runs today and on the internal reads that skip it: `NoteService` list and show, the `ActivityProvider` merged feed, exports, search, and the counts behind tab badges.
- [ ] 2.2 Notifications about an entry go only to members of its groups.

## 3. Tests

- [ ] 3.1 Unit tests: the filter per read path, the admin-is-not-a-member rule, the 400 and the guard.
- [ ] 3.2 `tests/e2e/ci/timeline-group-audience.spec.ts`: a custodian and a handler read the same case.
