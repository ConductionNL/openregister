## ADDED Requirements

### Requirement: An object trigger accepts every object event the engine fires

An object trigger's `event` MUST be accepted for every object event the engine fires to start flows (`object.created`, `object.updated`, `object.deleted`, `object.locked`, `object.unlocked`, `object.reverted`, `object.transitioned`, and the note events `object.noteAdded`, `object.noteEdited`, `object.noteDeleted`). An event the engine never fires MUST still be refused, naming the events it does fire.

#### Scenario: A lock trigger is accepted
- GIVEN a flow whose object trigger listens for `object.locked`
- WHEN the flow is validated
- THEN it is accepted

#### Scenario: An unknown event is still refused
- GIVEN an object trigger with event `object.moved`
- WHEN it is validated
- THEN it is refused with "Unknown trigger event", listing the events the engine fires
