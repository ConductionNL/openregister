# iafc-leave-and-facade notes

## 2026-12-22T15:01:20Z cc-7 (item 36 diagnosis only; nothing pushed)
- integriq main has NO remaining caller of the removed facade (`SystemOperationCredentials` / `resolveForSystemOperation` appear only as name constants in `lib/Service/SessionlessCredentials.php`).
- `Repair/MigrateStoredJobClasses` runs through `Service/SystemWrite::run()` -> `Service/OpenRegisterScope::runner()`. `SystemOperationContext` and `Kernel/Contracts/SystemOperationContextInterface` both still exist on openregister main; the interface->class alias is registered in openregister `Service/ContractBindings.php:273` (OR's own register()).
- Likely cause of "system-operation context is not available" during `occ upgrade`: integriq's container asks for the INTERFACE; when openregister's app container has not run its registration in that process, the alias is missing, the get() throws, `contract()` returns null, and the legacy static fallback is not callable (OR's `run()` is an instance method now), so `runner()` is null and SystemWrite refuses.
- Suggested fix (verify first by reproducing on a stack with `occ upgrade`): in `OpenRegisterScope::contract()`, when the interface does not resolve, resolve the concrete `OCA\OpenRegister\Service\SystemOperationContext` through the container (autowires without the alias) and use `[$instance, 'run']`. Add a unit test with a container that throws for the interface and returns the concrete class.
- Items 34, 35, 37 and the sourceStatus item untouched.

## 2026-12-22T15:39:51Z jc-8 (lane finished)
- integriq#5059 and jira-migration#18 opened, see iafc/RESULTS.md. Item 36 fixed as cc-7 suggested (container fallback to the concrete class), not reproduced on a live occ upgrade.
- Left: batched backfill (after iafc-import-keeps-states); null sourceStatus freeze is an engine question.
