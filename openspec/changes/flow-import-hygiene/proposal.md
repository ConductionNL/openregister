---
kind: code
---

# Proposal: flow import hygiene

Work package 16 of `integrations-as-flow-configuration` (integriq), Group A: bugs the local integration found after importing the Jira and GitHub flow packages. Engine findings 43 and 48, plus the repair that published imported drafts.

## Problem

- **`occ maintenance:repair` published imported draft flows.** The flow-version back-fill gives every flow without a version row a published version 1. An imported flow, and any flow created since versioning, has no version row until its first publish, so every repair run published them: 15 imported drafts on the integration instance. An import must never publish.
- **`ignoreWritesFrom` by slug is not live (finding 43).** The trigger filter compares the writing flow's uuid with the listed values as plain strings, so a package that lists a sibling flow by slug never matches, and the flows trigger each other.
- **A webhook flow without `runAs` is refused on import (F4).** The trigger check runs on every save, so a package whose webhook flows cannot know a user of the target instance fails to import, while a schedule trigger on a disabled flow is already allowed an empty `runAs`.
- **`check-migration-version-bump.php` defaults to `origin/development` (finding 48),** a branch that no longer exists, so `composer check:migration-version` without `--base` cannot run.

## Proposed change

1. The back-fill publishes version 1 only for an ENABLED flow without a version row. A disabled flow stays the draft it is: keeping it unpublished switches nothing off, and an import and a new flow both land disabled.
2. `FlowTriggerFilter` resolves each `ignoreWritesFrom` entry the way a step reference is resolved: a uuid as it is, a slug in the organisation and app of the flow that holds the trigger (`FlowLocator::resolveFlowReference`). A uuid match needs no lookup.
3. A webhook trigger on a disabled flow is validated like a schedule trigger: an empty `runAs` is accepted, every other check still runs, and enabling the flow validates in full. The webhook endpoint answers only for an enabled flow, so nothing fires without an identity. Both triggers share `TriggerWhileDisabledInterface`.
4. The migration-version check defaults to `origin/main`.
5. The trigger-index repair first deletes trigger rows whose flow no longer exists (`FlowTriggerMapper::deleteOrphaned`). A flow removed before `FlowService::delete()` forgot its rows kept its subscription, so every matching event named a flow nobody could load (88 `object.created` runs queued for one deleted flow).
6. Finding 44 is decided as documentation only (22 Dec 2026): OpenRegister's own configuration import keeps publishing the flows an app ships, because apps expect their automations live after install. It is recorded as the one exception to "an import never publishes"; user-driven imports land drafts.
7. A package import is per flow (F3): every flow is reported on its own, and a flow that fails leaves nothing behind. A changed graph on a published flow opens a new draft before the graph is saved; both now run in one transaction, so a refused save no longer leaves an empty draft as the flow's head.

## Out of scope

- The rest of WP16 (findings 35-42, 45); they follow in their own PRs.
