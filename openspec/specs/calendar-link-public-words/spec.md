# calendar-link-public-words Specification

## Purpose

The words a linked calendar event shows to the person the linked object is about, so a portal can
show a resident their appointment without a Nextcloud calendar and without the staff's own summary.

## Requirements

### Requirement: A calendar link may carry public words

A calendar link MUST be able to carry a public summary and a public location: the words the person the
linked object is about reads. A link without a public summary MUST be treated as internal.

#### Scenario: an existing link stays internal

- GIVEN a calendar link written before this change
- THEN its public summary and public location are null
- AND it is not among the object's public events
- @e2e exclude a stored-data default with no screen of its own; asserted by phpunit:Service\Calendar\PublicLinkedEventsTest::testAnExistingLinkStaysInternal (a link written without public words reads null for both and yields no public event)

### Requirement: An example-set appointment may be public

An example-set appointment MAY carry `public: {summary, location?}`. The install MUST write these onto the
link. The check MUST refuse a `public` that is not an object, lacks a summary, has an unknown field or a
location that is not text.

#### Scenario: a public appointment

- GIVEN an appointment with `public: {summary: "Identiteitscontrole", location: "Stadskantoor, balie 3"}`
- WHEN the set is installed
- THEN its link carries public summary "Identiteitscontrole" and public location "Stadskantoor, balie 3"
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ExampleSet\ExampleSetAppointmentsTest::testAPublicAppointmentCarriesItsPublicWords

#### Scenario: an appointment without public

- GIVEN an appointment without `public`
- WHEN the set is installed
- THEN its link carries no public words
- @e2e exclude no browser surface; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Service\ExampleSet\ExampleSetAppointmentsTest::testAPublicAppointmentCarriesItsPublicWords

### Requirement: An object's public events can be read without a user

`PublicLinkedEvents::forObject(uuid)` MUST return the object's links that have a public summary and a
start, as `{title, location, start, end}` (ISO 8601, '' for an absent location or end), earliest first,
reading only the link table, so no logged-in user is needed.

#### Scenario: internal and undated links are left out

- GIVEN an object with a public dated link, an internal link and a public link without a start
- WHEN its public events are read
- THEN only the public dated link comes back, in its public words
- @e2e exclude covered by tests/Unit/Service/Calendar/PublicLinkedEventsTest.php::testOnlyPublicDatedLinksComeBackEarliestFirst (phpunit)
