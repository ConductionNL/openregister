## ADDED Requirements

### Requirement: A new draft and a publish re-declare a flow's runAs for the acting user
Creating a draft of a flow and publishing a flow from the flow editor SHALL run the same trigger validation as saving it, for the user performing the action.

#### Scenario: The runAs user publishes
- GIVEN a flow with `runAs: admin` and `runAsDeclaredBy: temp`
- WHEN admin makes a new draft and publishes it in the UI
- THEN the published version carries no `runAsDeclaredBy`
- @e2e exclude {an editor HTTP action with no screen of its own; asserted by the unit test FlowEditorRedeclaresRunAsTest::testThePublishedFlowCarriesNoStampWhenTheRunAsUserPublishes, and the stamping itself by FlowTriggerValidatorTest}

#### Scenario: Another user with a grant publishes
- GIVEN the same flow and a user with a live grant to act as admin
- WHEN that user makes a new draft and publishes it
- THEN `runAsDeclaredBy` is that user
- @e2e exclude {an editor HTTP action with no screen of its own; asserted by the unit test FlowEditorRedeclaresRunAsTest::testAnotherUserWithAGrantBecomesTheDeclarerOnANewDraft, and the stamping itself by FlowTriggerValidatorTest}

#### Scenario: A user without a grant cannot keep a stale stamp
- GIVEN a user without a grant to act as admin
- WHEN they publish the flow
- THEN the publish is refused with the same reason a save gives
- @e2e exclude {an editor HTTP action with no screen of its own; asserted by the unit tests FlowEditorRedeclaresRunAsTest::testAPublishWithoutAGrantAnswers400AndPublishesNothing and FlowEditorRedeclaresRunAsTest::testANewDraftWithoutAGrantAnswers400AndCreatesNothing}

#### Scenario: Import and install paths are unchanged
- GIVEN a configuration import or an example set that publishes a shipped flow whose `runAs` is a service account
- WHEN an administrator runs it in a web request
- THEN the flow is published as before; only the editor's draft and publish actions re-declare runAs
- @e2e exclude {unchanged behaviour of paths this change does not touch: FlowVersionService takes no trigger validator, only FlowController::draft() and publish() call it; the import paths keep their own tests (ConfigurationFlowTransferTest, ImportedTriggerGuardTest)}
