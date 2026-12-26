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
