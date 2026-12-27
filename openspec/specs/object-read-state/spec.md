# object-read-state Specification

## Purpose
Per-user read state on an object: whether this user has seen it since it last changed, shown in lists and settable back to unread, so a handler sees what is new for them.

## Requirements

### Requirement: An object carries a read state per user (REQ-ORS-001)

The system SHALL keep, per user and per object, the moment the user last
saw it, and SHALL derive an unread flag by comparing that moment with the
object's last substantive change. A user SHALL be able to mark an object
read or back to unread by hand. The read state SHALL be private to that
user. A schema MAY declare which properties and which sub-resources count
as a substantive change; where it declares none, a change to any
non-computed property SHALL count.

#### Scenario: a change makes an object unread for the other reader
@e2e exclude covered by tests/Unit/Listener/ReadStateInvalidationListenerBehaviourTest.php::testASubstantiveChangeInvalidatesWithTheActorExcluded, tests/Unit/Service/Interaction/ReadStateServiceTest.php::testInvalidationSparesTheAuthor and tests/Unit/Db/ObjectReadStateMapperBehaviourTest.php::testInvalidateSparesTheEditor (phpunit)

- **GIVEN** two users who have both opened the same object
- **WHEN** one of them changes a declared property
- **THEN** the object reads unread for the other user and read for the one who changed it

#### Scenario: a recalculated computed field changes nothing

- **GIVEN** an object whose computed field is re-evaluated on a schedule
- **WHEN** the recalculation writes a new computed value
- **THEN** the object stays read for every user who had seen it
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Interaction\SubstantiveChangeEvaluatorTest::testARecalculatedComputedFieldIsNotSubstantive

#### Scenario: a re-save that only changes how values are stored changes nothing

- **GIVEN** an object a user has seen
- **WHEN** a background save writes it again with an empty value as '' instead of null, a list as its JSON text, 11 instead of 11.0, or a map's keys in another order
- **THEN** the object stays read for that user
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Interaction\SubstantiveChangeEvaluatorTest::testARepresentationOnlySaveIsNotSubstantive

#### Scenario: marking back to unread works
@e2e exclude covered by tests/Unit/Service/Interaction/ReadStateServiceTest.php::testMarkingUnreadRemovesOnlyTheCallersRow and tests/Unit/Db/ObjectReadStateMapperBehaviourTest.php::testMarkUnreadDeletesTheUsersRow (phpunit)

- **GIVEN** an object a user has read
- **WHEN** the user marks it unread
- **THEN** it reads unread for that user and stays read for everyone else

### Requirement: Unread is a filter and a badge, resolved in the query (REQ-ORS-002)

The object query and the search SHALL accept an unread filter for the
current user and SHALL return the unread flag with each row. The filter
SHALL be resolved inside the query, so paging and counts are correct, and
SHALL NOT be applied after the page is fetched. A saved view MAY carry the
filter. An object read SHALL return unread counts per sub-resource as one
map, so a page renders its tab badges without a call per tab.

#### Scenario: an unread-only list pages correctly
@e2e exclude covered by tests/Unit/Db/MagicMapper/MagicSearchHandlerUnreadPagingTest.php::testAnUnreadOnlyListPagesCorrectly (phpunit)

- **GIVEN** 120 objects of which 30 are unread for this user
- **WHEN** the list is requested with the unread filter and a page size of 25
- **THEN** the total is 30 and the second page holds the next 5 unread objects
- **AND** no page contains a read object

#### Scenario: the tabs badge from one read

- **GIVEN** an object with two unread files and one unread message for this user
- **WHEN** the object is read
- **THEN** the response carries counts of 2 for files and 1 for messages
- @e2e exclude covered by tests/Unit/Service/Interaction/ReadStateServiceTest.php::testTheTabsBadgeFromOneRead (phpunit)

### Requirement: Opening a record's page marks it read and badges its tabs (REQ-ORS-005)

OpenRegister's record page SHALL send `PUT .../read-state` once the record's data has rendered, and not when the page fails to load. It SHALL show the counts from `@self.unreadCounts` as badges on the matching tabs, and SHALL offer "Mark as unread" in its action menu, which sends `DELETE .../read-state`.

#### Scenario: an opened record is no longer unread

- **GIVEN** a record changed by a colleague after the user last opened it
- **WHEN** the user opens the record's page and it renders
- **THEN** `PUT .../read-state` is sent and the record no longer shows as unread on the Tables page

#### Scenario: a page that fails to load marks nothing

- **GIVEN** an unread record whose detail read fails
- **WHEN** the user opens its page
- **THEN** no `PUT .../read-state` is sent and the record stays unread

#### Scenario: the files tab shows what is new

- **GIVEN** a record with two files added since the user last opened it
- **WHEN** the user opens the record's page
- **THEN** the Files tab carries the badge 2

### Requirement: The Tables page shows unread records and filters on them (REQ-ORS-006)

The Tables page SHALL draw a row whose `@self.unread` is true in bold with an unread dot, and SHALL offer an Unread quick filter that adds `_unread=true` to the list query.

#### Scenario: only what changed

- **GIVEN** 40 records of which 6 changed since the user last opened them
- **WHEN** the user turns on Unread
- **THEN** the list shows the 6 records, each in bold, and the total says 6
