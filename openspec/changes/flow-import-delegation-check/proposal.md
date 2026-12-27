# Flow import passes the delegation check

## Why

A flow saved through the flow API has its trigger's `runAs` checked against the saver's delegation grants, and the server writes `runAsDeclaredBy`. A flow that arrives through a configuration import skipped both: `ConfigurationFlowTransfer` wrote the bundle's nodes as they came, an incoming `runAsDeclaredBy` included. At fire time a missing or self-equal stamp means no grant is checked, so a bundle from a URL, a Git source or an app could make a trigger run as any user. Reported in #7895; story #17381.

## What changes

- `ConfigurationFlowTransfer` drops every incoming `runAsDeclaredBy` from an imported flow's nodes.
- It then runs `FlowTriggerValidatorInterface::validate()` on the flow, with the importing user as the saver, before the flow is written. A refusal throws; `ImportHandler::importFlowComponent()` already counts it in `skipped.flows`.

## Out of scope

- An import with no user session (an app install from a background job). The validator treats that as code-initiated and asserts no delegation; whether such an import may keep a `runAs` naming a user is a separate decision.
- Re-validating triggers on `adopt()`, and refusing a `runAs` without a stamp at fire time.
