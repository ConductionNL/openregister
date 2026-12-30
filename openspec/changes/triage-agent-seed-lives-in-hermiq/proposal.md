# The triage agent seed lives in Hermiq

## Why
The requirement "A seeded read-only triage agent, as data" describes a repair step but names no file, and a reader looks for it in OpenRegister, where it is not. Agents moved to Hermiq with the chat-engine decommission, and the step is `lib/Repair/SeedHydraTriageAgent.php` there.

## What changes
- The requirement names Hermiq's `lib/Repair/SeedHydraTriageAgent.php` as the step.
- The scenario "Seeding twice creates one agent" is linked to Hermiq's `SeedHydraTriageAgentRunTest::testAnExistingAgentIsNotSeededAgain`, which asserts a second run saves nothing.

No code changes in OpenRegister. Hermiq's tests already cover the idempotency and the read-only grants (`testSeededGrantsResolveToReadToolsOnly`, `testReadGrantsAreWildcardsOverHydraSchemasOnly`).

Story: ConductionNL/openregister#17889
