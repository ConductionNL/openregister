# Tasks: timeline-entry-visibility

## 1. Notes

- [x] 1.1 `visibility` on note create, update and read in `NoteService`, stored in the comment's reference metadata; default and read-time fallback `internal`.
- [x] 1.2 `update` guard on setting it; audit entry on the object when it changes.

## 2. Feed

- [x] 2.1 `visibility` on every merged row in `ActivityProvider`; `visibility` query parameter; enforced public view for callers without `update`.
- [x] 2.2 Chip on the notes leaf, toggle for users with `update`, filter chip on the feed.
      The notes and activity leaves are `CnNotesCard` / `CnActivityTab` in
      `@conduction/nextcloud-vue`, not in this repository, so the chip, the
      toggle and the filter chip ship from there. OpenRegister's half of that
      task is done: every note row carries `visibility`, and both list
      responses carry `canSetVisibility`, so the library can draw the toggle
      without a second permission probe.
      Done 2026-12-05 (or-x2) in nextcloud-vue#2866 (development): `CnNotesCard`
      and `CnActivityTab` read that `canSetVisibility`, so OpenRegister's
      built-in tabs show the chip, the toggle and the filter (fixed at public
      for a reader) without the host passing a prop. jest 48 visibility tests
      green. OpenRegister picks it up with its next `@conduction/nextcloud-vue@dev` bump.

## 3. Tests

- [x] 3.1 `tests/e2e/ci/timeline-visibility.spec.ts`: write two notes, make one public, read the feed as a reader and as a handler.
- [x] 3.2 Unit tests for defaults, the guard, the audit entry and the enforced filter.
