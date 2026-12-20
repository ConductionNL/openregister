# Lane system-operation-contract-1220 (Ruben, 20 Dec 2026): SystemOperationContext becomes a contract, no static calls anywhere

Read accounts/WORKER.md first. Repos: ConductionNL/openregister, ConductionNL/integriq, ConductionNL/pipelinq. You own all three for this change.

## Why
Ruben: remove the static calls and switch to contracts, in every app at once, not openregister first and the others later. Today `OCA\OpenRegister\...\SystemOperationContext` keeps process-wide state behind static run/isActive/suspend/assertSystem, called by class name from openregister itself, integriq (lib/Service/SystemWrite.php, lib/.../JobRun.php) and pipelinq (lib/Service/ObjectEventSilence.php). Those are phpmd StaticAccess findings and a hidden cross-app coupling.

## Do
1. openregister: add `lib/Kernel/Contracts/SystemOperationContextInterface.php` (same folder and style as the other Kernel\Contracts interfaces) with instance methods run/isActive/suspend/assertSystem; one implementation that holds the state (a shared service registered in Application::register so every consumer gets the same instance). Move every openregister call site to constructor injection of the interface. Delete the static methods in the same PR once no openregister caller is left.
2. integriq and pipelinq: inject `SystemOperationContextInterface` and call the instance methods. They must keep working when openregister is NOT installed or is older: resolve it optionally (the same guarded pattern these apps already use for other OpenRegister contracts; search their lib/ for `Kernel\Contracts`) and fall back to the behaviour they have today when it is absent. Never point a lookup at a name that does not exist (a duck-typed lookup that answers nothing fails silently).
3. Tests: unit tests for the implementation (state, nesting, suspend, assertSystem) and for each consumer with a test double of the interface; also the 'openregister absent' path in integriq and pipelinq.
4. Merge order matters: openregister first, then integriq and pipelinq. Open all three PRs non-draft to main from feature/system-operation-contract-<date>; put 'merge after openregister#<n>' at the top of the integriq and pipelinq PR bodies and write `READY` lines in COORDINATOR-QUEUE.md in that order. phpmd StaticAccess for SystemOperationContext must read 0 in all three repos.

End heartbeat: `end system-operation-contract-1220 or#<n> integriq#<n> pipelinq#<n>`. Create accounts/done/system-operation-contract-1220 when all three are open and green.
