# Lane or-static-systemoperation-compat-1221: OpenRegister keeps a static-compatible SystemOperationContext entry point

> **FAST TRACK (decided by the laptop session on Ruben's overnight mandate, 21 Dec ~01:15): priority 0.** Merge on local green is authorised. Hand back `MERGE ON LOCAL GREEN openregister#<n> or-static-systemoperation-compat-1221` in COORDINATOR-QUEUE.md; the laptop merges within 30 minutes.

## Problem (bisected by apps-extra-b8, 20/21 Dec)
openregister#16497 turned `SystemOperationContext::isActive()` (and possibly `run()` and other statics) from static into instance methods behind `Kernel\Contracts\SystemOperationContextInterface`. Apps that still call them statically now fail quietly:
- dossiq main 8deb12ab;
- the dossiq on cloud (0.4.77-beta.20261203125619);
- possibly others.
Example: the portal and demo seed creates nothing. OR 2.2.0-beta.5 (which carries openregister#16509, needed for Ruben's GitHub and Jira test) is held until this is safe.

## Decision
Additive backward compatibility in OpenRegister, not a forced app update. Restore the removed **static** methods on `OCA\OpenRegister\Service\SystemOperationContext` (same class name, same signatures as before #16497) as `@deprecated` shims that delegate to the injected instance (resolve `SystemOperationContextInterface` from `\OC::$server`, the same instance the container gives everyone, so static and injected callers share one state). Keep the new contract as the primary API.

## Do
1. Find every static call across the fleet: `gh search code --owner ConductionNL 'SystemOperationContext::'`, plus a grep of the main clones. List them in the PR body; that list is the shim surface.
2. Implement the shims, plus PHPUnit:
   - a static call and an injected call see the same active state, both ways round;
   - a static run() inside an injected run() nests correctly;
   - the shims are marked deprecated.
3. Verify the regression is gone: seed a portal or demo set with dossiq main (or the cloud dossiq version) against OR with the shim, and check that objects are created. If seeding is too heavy, write a unit or integration test that reproduces the static isActive() path and fails without the shim.
4. Run PHPUnit per folder **in the foreground** (a background run dies when the session hands back); `COMPOSER_PROCESS_TIMEOUT=0`. Run the static checks on the changed files.
5. Hand back MERGE ON LOCAL GREEN. In apps-extra-b8's terms: once it's merged, OR 2.2.0-beta.5 can be cut, and then cloud's dossiq doesn't need updating first.

Finished when merged. Then create accounts/done/or-static-systemoperation-compat-1221 and write one line in COORDINATOR-QUEUE.md for b8 ("OR beta.5 unblocked"). Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. No trailers. Kill processes by PID only.
