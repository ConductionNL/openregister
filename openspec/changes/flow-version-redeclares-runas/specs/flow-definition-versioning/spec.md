## ADDED Requirements

### Requirement: A new draft and a publish re-declare a flow's runAs for the acting user
Creating a draft of a flow and publishing a flow SHALL run the same trigger validation as saving it, for the user performing the action.

#### Scenario: The runAs user publishes
- GIVEN a flow with `runAs: admin` and `runAsDeclaredBy: temp`
- WHEN admin makes a new draft and publishes it in the UI
- THEN the published version carries no `runAsDeclaredBy`

#### Scenario: Another user with a grant publishes
- GIVEN the same flow and a user with a live grant to act as admin
- WHEN that user makes a new draft and publishes it
- THEN `runAsDeclaredBy` is that user

#### Scenario: A user without a grant cannot keep a stale stamp
- GIVEN a user without a grant to act as admin
- WHEN they publish the flow
- THEN the publish is refused with the same reason a save gives
