# The workflow-in-import spec matches the import

## Why
`openspec/specs/workflow-in-import/spec.md` had 66 scenarios saying an import deploys workflows to n8n and Windmill, wires them as schema hooks and tracks them as `DeployedWorkflow` rows. All of that was removed on 2026-09-03 with the external engine layer ("one flow engine, and it is ours", #3382, commit 4112b935e): zero engines were configured, every path was unreachable, and the four scheduled workflows named an engine type the registry never supported. The spec stayed, so a reader is told workflows deploy on import, and its scenarios cannot be linked to tests that do not exist.

## What changes
- The spec is rewritten to what ships: a `workflows` entry in an import file is accepted and not deployed; the result keeps an empty `workflows` section with its four buckets; the export keeps an empty `workflows` list. Its replacement, installing a schema's flows and webhooks on import, is named and linked to `event-driven-architecture`.
- Each remaining scenario is linked to a test that names a class and method. One test is new: `ExportHandlerTest::testExportConfigCarriesAnEmptyWorkflowsSection`.
- The `workflows` result and export keys stay as a stable response shape for API clients; removing them would change the format and is not part of this change.
- `data-import-export` stops saying workflows are deployed between schemas and objects.

## Not in this change
`workflow-engine-abstraction` and `workflow-integration` describe the same removed layer and are not touched here; a follow-up story covers them.

Story: ConductionNL/openregister#17983
