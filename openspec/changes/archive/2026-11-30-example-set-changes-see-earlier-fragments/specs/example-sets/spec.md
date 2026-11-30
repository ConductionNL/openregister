# example-sets

## MODIFIED Requirements

### Requirement: A set may change an object it did not create and undo exactly that (REQ-EXS-011)

A fragment MAY declare `changes`: each with a `key`, a `register`, a `schema`, a `where` that finds exactly one existing object by business key, and `set` (dot path to value) and/or `append` (dot path to one value added to the list there). The check SHALL refuse a change whose `where` finds no object or more than one (naming the count; two organisations may hold the same business key) or whose result its schema refuses. When the check finds no object on the instance, it SHALL look among the objects the set declares in earlier fragments of the same install, in the same register and schema, with the same matching as a lookup. One such object SHALL satisfy the change, the change SHALL be validated against that object as declared, and the install SHALL make the change on the object once the earlier fragment has written it. Install SHALL write only what differs, SHALL record the previous value of every path it set, the values it appended, and any map it created on the way to a path. A change already fully present SHALL NOT be recorded. Remove SHALL put back exactly the recorded values and leave every other part of the object as it is then. A path whose value is no longer the one the change wrote (somebody edited it after the install) SHALL be left as it is and named in the output as left in place, as for app config and user preferences.

#### Scenario: A sign-in mode added to a portal is taken off again
- **GIVEN** a portal row with sign-in modes `["password"]` that the set did not create
- **WHEN** a set appends `nextcloud` to `authentication.modes` and sets a card in `authentication.modeLabels`, somebody renames the portal, and the set is removed
- **THEN** the portal SHALL have modes `["password"]`, no `modeLabels`, and its new name

#### Scenario: A change on an object another app's fragment creates installs on a fresh instance
- **GIVEN** a fresh instance, a pipelinq fragment that creates the campaign event `EVT-2026-0012`, and a later portaliq fragment that changes the campaign event whose `reference` is `EVT-2026-0012`
- **WHEN** the set is checked and installed
- **THEN** the check SHALL NOT refuse the change, and the installed event SHALL carry what the change sets

#### Scenario: A change on an object nobody declares is still refused
- **GIVEN** a fresh instance and a change whose `where` matches no object on the instance and no object the set declares
- **WHEN** the set is checked
- **THEN** the check SHALL refuse the change as before, naming the `where`
