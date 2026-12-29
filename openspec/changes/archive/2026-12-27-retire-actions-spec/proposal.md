# Retire the actions spec

## Why

`openspec/specs/actions/spec.md` specifies schema-attached workflow actions: a CRUD API under `/api/actions`, execution on object lifecycle events, sync and async modes, retries and cron schedules, all with an external `engine` and `workflowId`. None of it exists any more. OpenRegister keeps one flow engine (ADR-065), and `Version1Date20260903150000` drops the `oc_openregister_actions` table. The scenarios cannot be linked to a test, and "Filtered list" names a route that `appinfo/routes.php` does not have.

## What changes

- REMOVED `actions`: REQ-001 to REQ-005, each with the reason and a pointer to `single-flow-engine`.
- The six `@spec openspec/specs/actions/spec.md` tags in code are retargeted. In `ConditionMatcher`, which matches RBAC conditions, they now point at the `row-field-level-security` requirements for conditional matching, MongoDB-style operators and dynamic variables. In `OasService` the tag is dropped, because both places already name their real specs (`deprecate-published-metadata`, `oas-validation`).

No behaviour changes.

## Impact

Specs and docblocks only. Tracking story: ConductionNL/openregister#17806. Same pattern as `spec-drift-download-actions-settings` (#17887) for `action-registry`.
