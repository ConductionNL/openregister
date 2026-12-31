# The workflow specs describe the flow engine, not the removed adapters

## Why

The n8n and Windmill adapters, `WorkflowEngineInterface`, `WorkflowEngineRegistry`
and the hook executor around them were removed on 2026-09-03 (#3382, commit
4112b935e). `openspec/specs/single-flow-engine/spec.md` already records that
OpenRegister drives no external workflow engine. Two older specs were never
updated and still promise that code as shipped:

- `openspec/specs/workflow-engine-abstraction/spec.md` (status `done`)
- `openspec/specs/workflow-integration/spec.md` (status `done`)

A reader comparing them with `lib/` finds requirements for classes that do not
exist, and the spec-coverage tooling counts scenarios no test can meet.

## What changes

- Every requirement that describes only the removed adapter layer is removed
  from both specs. The replacement is OpenRegister's own flow engine
  (`lib/Service/Flow/`, reached from Nextcloud's workflow engine through
  `lib/WorkflowEngine/RunFlowOperation`), as decided in ADR-065 and #3382.
- A requirement that describes behaviour OpenRegister still has is rewritten
  to name the class that does it, and each of its scenarios links a test by
  class and method or carries a reasoned `@e2e exclude`.
- The three HTTP surfaces that ended up in workflow-engine-abstraction
  (lifecycle transitions, storage migration, magic-table sync) are live code;
  they stay, with their controllers and tests named.

`design.md` lists every requirement of both specs with its verdict.

## Out of scope

- Any change to code. This is a spec correction; no behaviour changes.
- Moving the three HTTP-surface requirements into specs of their own.

## Refs

- Story: ConductionNL/openregister#20137
- Removal: ConductionNL/openregister#3382
- Replacement spec: `openspec/specs/single-flow-engine/spec.md`
