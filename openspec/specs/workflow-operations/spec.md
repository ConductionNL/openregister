---
status: done
---

# workflow-operations Specification

## Purpose

This spec used to define the operations around external workflow engines: persisted hook execution history, scheduled workflow triggers, test hook dry runs, the schema Workflows tab and execution history retention. All of that code was removed with the engine layer on 2026-09-03 (#3382, migration `Version1Date20260903150000`), and the approval-chain requirement left earlier (`approval-chain-spec-sync`, #17742). OpenRegister runs flows on its own engine (`openspec/specs/single-flow-engine/spec.md`, the `flow-*` specs): runs and retention in `flow-runs`, schedules in `flow-scheduled-trigger`, trying a flow in `flow-test-run`, editing in `flow-editor`.

## Requirements

The requirements for execution history, scheduled workflow triggers, test hook / dry-run execution, the workflow configuration UI and execution history retention were removed with that code by the change `retire-removed-workflow-specs` (#22440). No requirement remains in this spec.
