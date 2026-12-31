## ADDED Requirements

### Requirement: A report template MUST be renderable only by its audience
A template MAY declare `audience` with `groups` (Nextcloud group ids) and `disabledFor` (organisation uuids). A user outside every named group, or whose active organisation is listed in `disabledFor`, MUST be refused with 403 when rendering. A template without an audience is open to everyone who can read it.

#### Scenario: Only the audience may render
- GIVEN a template whose audience is group `controllers`
- WHEN a user outside that group renders it
- THEN the render is refused

#### Scenario: Switched off for an organisation
- GIVEN a template switched off for organisation A
- WHEN a user whose active organisation is A renders it
- THEN the render is refused

### Requirement: A report template MUST be listed only to its audience
The `report-templates` schema MUST carry an authorization block that applies the same audience to the objects API, so a template is listed and read only where it may be rendered. Read MUST be allowed when the template belongs to the caller's active organisation and either names no `audience.groups` or the caller is in one of them. A template whose `audience.disabledFor` holds the caller's active organisation MUST be denied on read where `openregister.deny_enforcement` is `enforcing`, as every conditional deny is; the render check refuses it in every mode. Create, update and delete MUST be limited to administrators; the template's owner keeps write access through the owner bypass. `audience.groups`, when present, MUST hold at least one group.

@e2e exclude authorization rules on the objects API with no screen of their own; asserted by phpunit:OCA\OpenRegister\Tests\Unit\Settings\ReportTemplateAudienceListingTest, which runs the shipped block through the real permission handler and condition matcher

#### Scenario: A user outside the audience does not see the template listed
- GIVEN a template whose audience is group `controllers`
- WHEN a user outside that group lists the templates
- THEN the template is not listed

#### Scenario: A template switched off for an organisation is not listed there
- GIVEN a template switched off for organisation A
- AND `openregister.deny_enforcement` is `enforcing`
- WHEN a user whose active organisation is A lists the templates
- THEN the template is not listed
