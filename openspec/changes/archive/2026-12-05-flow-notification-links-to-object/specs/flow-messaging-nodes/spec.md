## ADDED Requirements

### Requirement: A flow notification about a stored object links to it

A send-notification step's notification for an item that carries an `@self`
envelope with a register, a schema and an id MUST name all three on the
notification, so the notifier sets its link and its primary "View" action to
the object's detail page (the owning app's deep link when one is claimed).

#### Scenario: a case transition notification opens the case
- GIVEN a dossiq case transition whose notify step sends to a group
- AND the case item carries `@self` with register 12, schema 34 and id `c-1`
- WHEN the notification is prepared for a recipient
- THEN its link is the case's detail page `/apps/dossiq/cases/c-1`
- AND it carries a primary "View" action to that page

#### Scenario: an item built mid-flow without an envelope
- GIVEN an item with a uuid but no `@self` register or schema
- WHEN the notification is prepared
- THEN it carries no object link, as before
