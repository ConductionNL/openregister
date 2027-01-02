# Flow versions re-declare runAs for the acting user

## Problem
Saving a flow stamps each trigger's `runAs` with who declared it (`runAsDeclaredBy`) and refuses a saver without a delegation grant. Making a new draft and publishing it skip that step, so a stamp left by an earlier saver survives. On live.commonground.nu 16 cron flows kept depending on a temporary account after an admin re-saved them (openregister#16717).

## Change
The flow editor's draft and publish actions (`FlowController::draft()` and `publish()`) run the same trigger validation a save runs, for the user performing the action. Configuration import, example sets and install paths call the version service directly and are unchanged: they keep publishing shipped flows as before. The stamp is rewritten for that user, stripped when the user is the `runAs` account, and the action is refused without a live grant.

## Impact
Behaviour only; no schema change. A refusal answers 400 with the validator's message. Code-initiated calls (no session) keep skipping the grant check, as a save does.
