# object-interactions

## ADDED Requirements

### Requirement: A timeline entry may be for named groups only

A note or timeline entry SHALL accept `audienceGroups`, a list of Nextcloud
group ids. An entry with a non-empty list SHALL be internal, and a request
that also sets `visibility` to `public` SHALL be refused with 400. Only a
user with `update` on the object SHALL set or change the list, and a change
SHALL write an audit entry on the object with both lists. Every read path,
meaning the notes list, a single note, the merged activity feed, exports,
search and notifications about the entry, SHALL serve the entry only to a
reader who is a member of one of the groups. Instance admin SHALL NOT count
as membership. An entry served to nobody SHALL NOT be counted in a badge or
a total.

#### Scenario: a custodian reads an entry for the custodian group

- **GIVEN** an entry on a case with `audienceGroups: ["vertrouwenspersonen"]`
- **WHEN** a member of `vertrouwenspersonen` with read on the case opens its timeline
- **THEN** the entry is listed
- @e2e exclude {proposal only; the e2e lands with the code}

#### Scenario: a handler does not see it, nor count it

- **GIVEN** the same entry and a handler with read on the case who is not in `vertrouwenspersonen`
- **WHEN** the handler opens the timeline, the notes list, the feed export or the tab badge
- **THEN** the entry is in none of them and no count includes it
- @e2e exclude {proposal only; the e2e lands with the code}

#### Scenario: an entry for named groups cannot be public

- **GIVEN** a request that writes a note with `audienceGroups` and `visibility: public`
- **WHEN** it is sent
- **THEN** the response is 400 and nothing is written
- @e2e exclude {validation, covered by unit tests when built}
