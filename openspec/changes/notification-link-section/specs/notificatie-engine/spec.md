## ADDED Requirements

### Requirement: An object-detail link can open on a section

An `object-detail` action target MAY carry a `section`: the id of a part of the object page, made of lowercase letters, digits and dashes, starting with a letter or digit, at most 64 characters. The dispatcher SHALL add it to the link it builds as the `section` query parameter, after the `#` when the link is a hash route, so the page can scroll to that section once it has loaded. The same holds for a relation target. A target without a `section` SHALL build the same link as before. The schema save SHALL refuse a `section` that is not a section id with `notification-action-bad-target`, naming the rule and the action.

#### Scenario: A notification action names a section
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own; covered by ObjectDetailSectionTest (phpunit)

- **GIVEN** a notification rule whose action declares `target: { "kind": "object-detail", "section": "pub-tables" }`
- **WHEN** the dispatcher resolves the action for the triggering object
- **THEN** the link opens the object's page with `section=pub-tables`, so the page scrolls to that section

#### Scenario: A relation target names a section
@e2e exclude a background event, listener, job or outbound delivery with no screen of its own; covered by ObjectDetailSectionTest::testARelationLinkOpensOnTheSection (phpunit)

- **GIVEN** an action declares `target: { "kind": "object-detail", "object": { "kind": "relation", "field": "publication" }, "section": "pub-tables" }`
- **WHEN** the dispatcher resolves the related publication the recipient may read
- **THEN** the link opens that publication's page with `section=pub-tables`

#### Scenario: A section that is not a section id is refused
@e2e exclude a schema-save refusal with no screen of its own; covered by NotificationContentValidatorTest::testAnObjectDetailSectionIsASectionId (phpunit)

- **GIVEN** a schema whose notification rule declares an `object-detail` target with `section` `"Pub Tables"`
- **WHEN** the schema is saved
- **THEN** the save is refused with `notification-action-bad-target`, naming the rule and the action
