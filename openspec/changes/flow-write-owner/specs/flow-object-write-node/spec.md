# Delta: flow-object-write-node

## ADDED Requirements

### Requirement: An object-write step may name the owner of what it writes (REQ-OWN-017)
An object-write step MAY carry `owner`, a uid or a template resolved against each item, or a list
of them of which the first that names an existing account SHALL be used; the owner SHALL be stored as
the account directory spells the uid. A create
SHALL give the new object that owner. An update, or an upsert that matches, SHALL move the object to
that owner when it is another existing account, enabled or disabled, also when nothing else on the
object changes, and SHALL record the change as its own audit entry. The run identity SHALL remain
the writer of every write. A name that is no account, or a template that resolves to nothing, SHALL
leave the owner to the run identity on a create and unchanged on an update, and the item SHALL
report `ownerUnresolved`. A dry run SHALL report the owner it would set. `owner` SHALL be refused
with `delete` and with `bulk`.

#### Scenario: A created record is owned by the named user
@e2e exclude a server-side flow step with no screen of its own; covered by PHPUnit ObjectWriteNodeOwnerTest
- GIVEN an object-write step with `owner: "{{case.behandelaar}}"` whose run identity may assign records in that schema
- WHEN it creates a record and the template resolves to an existing user, enabled or disabled
- THEN the record's owner is that user, and the run identity is the writer

#### Scenario: An update moves the owner
@e2e exclude a server-side flow step with no screen of its own; covered by PHPUnit ObjectWriteNodeOwnerTest
- GIVEN an existing record owned by user A
- WHEN the step updates it with an owner that resolves to user B
- THEN the owner becomes B, with an `ownership_handover` audit entry written by the run identity

#### Scenario: An unknown user falls back
@e2e exclude a server-side flow step with no screen of its own; covered by PHPUnit ObjectWriteNodeOwnerTest
- GIVEN the template resolves to a uid that does not exist, or to nothing
- WHEN the step writes
- THEN the owner is the run identity (create) or unchanged (update), and the item reports `ownerUnresolved`

#### Scenario: The dry run reports the owner
@e2e exclude a server-side flow step with no screen of its own; covered by PHPUnit ObjectWriteNodeOwnerTest
- GIVEN a step with `owner` over a record owned by A whose item names B
- WHEN the flow runs as a dry run
- THEN the item's `_write` reports `owner` B and `ownerChanged` true, and nothing is written

### Requirement: Naming an owner needs a right, at save time and at run time (REQ-OWN-018)
A step with `owner` SHALL require the node right `flow.node.object-owner` of its author on every
save path. Before anything of an item is written, and in a dry run, the step SHALL ask whether its
run identity may assign that record (the stored record, or the record it is about to create) and
SHALL fail the item, with the reason and without writing it, when it may not.

#### Scenario: No right, no owner change
@e2e exclude a server-side flow step with no screen of its own; covered by PHPUnit ObjectWriteNodeOwnerTest and ObjectOwnershipAssignVerbTest
- GIVEN a run identity without the right to assign records in the step's schema
- WHEN a step with `owner` runs, or is saved by an author without `flow.node.object-owner`
- THEN the item fails before anything of it is written, and the save is refused, each with the reason

#### Scenario: A rule that depends on the record decides on the real record
@e2e exclude a server-side flow step with no screen of its own; covered by PHPUnit ObjectWriteNodeOwnerTest
- GIVEN an `assign` rule the stored record (or the record to be created) does not satisfy
- WHEN the step would move that record to another owner, or create it owned by another user
- THEN the item fails before its data is written, and no handover is attempted
