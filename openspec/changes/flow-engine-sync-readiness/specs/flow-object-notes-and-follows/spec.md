## ADDED Requirements

### Requirement: An object-note step writes a note on the object of each item (G-OR5)

The flow engine SHALL offer a step `openregister.object-note` with the config
`uuid` (a template naming the object; default the item's own `uuid` or
`@self.id`), `message` (a template, required), `visibility` (`internal` or
`public`), `externalId` (a template naming the note's id in the system it is
copied from), `dedupe` (`none`, `externalId` or `message`; default `none`) and
`author` (a template naming the account the note is filed under).

The step SHALL act as the run identity (`runAs`, else the person who
triggered the run) and SHALL refuse an object that identity may not update,
before it writes anything on it. A note SHALL be filed under the run identity,
or under `author` when it renders to another account; filing under another
account SHALL be refused unless the run identity is an administrator, and
SHALL be refused for an account that does not exist or is disabled.

A note written with an `externalId` SHALL keep it, and the note SHALL show it
as `externalId` when read. With `dedupe: externalId` a note whose source id the
object already carries SHALL be skipped. With `dedupe: message` a note whose
text the object already carries SHALL be skipped, counting repeats: an object
that holds a text once takes a second copy when the items carry it twice. Each
item SHALL leave the step with `_note: {outcome: created|present, noteId}`.

#### Scenario: Comments copied twice are written once

- **GIVEN** two items for case `case-1` carrying comments `c-1` "First" and `c-2` "Second"
- **AND** a step with `externalId: "{{comment.id}}"` and `dedupe: externalId`
- **WHEN** the flow runs, and runs again with a third comment `c-3`
- **THEN** the first run writes two notes as the run identity with their source ids
- **AND** the second run reports `present` for `c-1` and `c-2` and writes only `c-3`
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (ObjectNoteNodeTest, ObjectFollowNodeTest, NoteServiceTest)

#### Scenario: Text dedupe counts repeats

- **GIVEN** an object with one note "Same"
- **WHEN** a step with `dedupe: message` receives "Same", "Same" and "New"
- **THEN** the outcomes are `present`, `created`, `created`
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (ObjectNoteNodeTest, ObjectFollowNodeTest, NoteServiceTest)

#### Scenario: Only an administrator run files a note under another account

- **WHEN** a run that acts as an ordinary user names `author: anna`
- **THEN** the step fails and no note is written
- **AND** the same step in a run that acts as an administrator files the note under `anna`
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (ObjectNoteNodeTest, ObjectFollowNodeTest, NoteServiceTest)

#### Scenario: An object the run may not change fails the step

- **WHEN** the run identity may not update the object an item names
- **THEN** the step fails naming the object
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (ObjectNoteNodeTest, ObjectFollowNodeTest, NoteServiceTest)

### Requirement: An object-follow step makes a user follow the object of each item (G-OR6)

The flow engine SHALL offer a step `openregister.object-follow` with the config
`uuid` (as for the note step), `userId` (a template, required) and `notify`
(true, false or absent). The step SHALL act as the run identity and SHALL
refuse an object that identity may not update.

The follower SHALL be an enabled account that may read the object. A follower
that is not, SHALL NOT follow, and the item SHALL leave with
`_follow.outcome: refused` and a reason, without failing the step. An existing
follow SHALL be kept (`present`), with a configured `notify` applied to it; a
new follow SHALL report `followed`.

#### Scenario: Watchers follow their case

- **GIVEN** items naming watchers `anna` (may read), `bob` (already follows), `carl` (may not read) and `ghost` (no account)
- **WHEN** the follow step runs
- **THEN** the outcomes are `followed`, `present`, `refused` (may not read the object) and `refused` (not an enabled user account)
- **AND** only `anna`'s follow is stored
- @e2e exclude flow engine node without UI of its own; covered by PHPUnit (ObjectNoteNodeTest, ObjectFollowNodeTest, NoteServiceTest)
