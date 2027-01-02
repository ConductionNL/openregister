# Tasks: retire-removed-workflow-specs

- [x] Compare each requirement of workflow-engine-abstraction and workflow-operations with `lib/`, `appinfo/routes.php` and `src/`: workflow-engine-abstraction already holds only live surfaces; every workflow-operations requirement describes removed code
- [x] Write the REMOVED delta for the five workflow-operations requirements, with reason and migration
- [x] Sync the delta into `openspec/specs/workflow-operations/spec.md`
