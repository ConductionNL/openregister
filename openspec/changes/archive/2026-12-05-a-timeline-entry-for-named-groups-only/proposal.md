---
kind: code
depends_on: [timeline-entry-visibility]
---

# Proposal: a-timeline-entry-for-named-groups-only

## Summary

A timeline entry may name the Nextcloud groups that may read it. Such an
entry is internal, and every read path serves it only to a reader in one of
those groups. `visibility` today has two sides of the counter, internal and
public. An entry that only part of the internal side may see has nowhere to
go.

## Why

dossiq's a-report-without-an-account-is-a-case-type task T04 (blocked on
this) records on the case's timeline that a custodian revealed who made a
report filed without an account: who asked, the motivation, when, which
fields. Not the revealed values. The Whistleblowers Protection Act
(Wet bescherming klokkenluiders) keeps the reporter's identity from the
handlers. Even the fact that a reveal happened, and why, belongs to the
custodian group alone (the dossiq proposal: "visible to the custodian group
only"). With `internal | public` the entry is either readable by every
handler of the case, or not written at all.

The same need recurs: a confidential HR note on a personnel case, a
security officer's note on an incident, a privacy officer's note on a data
subject request.

## What changes

- A note, and a timeline entry an app writes, accepts `audienceGroups`: a
  list of Nextcloud group ids. Absent or empty means no group restriction,
  so `visibility` decides as today.
- An entry with `audienceGroups` is internal. A request that also asks for
  `public` is refused with 400.
- Setting or changing `audienceGroups` needs `update` on the object, as
  setting `visibility` does. The change is written to the object's audit
  trail with both values.
- Every read path drops an entry with `audienceGroups` for a reader in none
  of the groups: the notes list and a single note, the merged activity feed,
  exports, search results, and notifications about the entry. Being an
  instance admin does not count as membership. The filter runs on the
  server, never only in the leaf that renders the entry.
- A dropped entry is not counted in a tab badge or a total.

## Out of scope

- Restricting other leaves (files, mails) by group; they keep their own
  sharing.
- A UI to choose groups on a note in `CnNotesCard`. Apps write such entries
  through the API. The chip and the picker are a nextcloud-vue follow-up.

## Consumers

- dossiq: a-report-without-an-account-is-a-case-type T04 (the reveal entry
  for the custodian group) and T07 (see it on the timeline).
