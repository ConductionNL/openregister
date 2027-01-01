# notificatie-engine (delta)

## ADDED Requirements

### Requirement: A template can name the object's own uuid and a short reference

A notification template SHALL render `{{ _uuid }}` as the firing object's own uuid and `{{ _reference }}` as the first eight hex characters of that uuid in upper case. Both names SHALL be answered from the render context only, never from the object's data and never through a relation display-name lookup. Placeholder names starting with an underscore are reserved for the templating.

#### Scenario: The reference fills in
- GIVEN a notification rule on a schema whose template says `Uw referentie: {{ _reference }}`
- WHEN the rule fires for an object with uuid `3f2a9c1e-7b4d-4e21-9a0c-5d6e7f809a1b`
- THEN the message reads `Uw referentie: 3F2A9C1E`

#### Scenario: The uuid fills in as itself
- GIVEN a template with `{{ _uuid }}`
- WHEN it renders for an object
- THEN it shows the object's full uuid
- AND the uuid is not looked up as a related object

#### Scenario: An object property of the same name wins nothing
- GIVEN an object that has its own property `_reference`
- WHEN the template renders
- THEN `{{ _reference }}` is still the reserved value
