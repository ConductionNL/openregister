## Why

A dry run builds its run context with only the run mode and the pins, so it carries no `triggeredBy`. Every step that refuses an unattributed run (`openconnector.apply-mapping`, the object reads that act as the run's actor) then fails the dry run, although the same flow started by the same user runs. Integriq's `github-issues-poll` cannot be tried at all for this reason (ConductionNL/openregister#17250, found in ConductionNL/integriq#5278).

## What changes

- A dry run, with an example payload or against an object, acts as the signed-in user who started it: its context carries that user as `triggeredBy`, as a live run started by them does.
- With nobody signed in, the context stays unattributed, as before.

## Impact

`FlowDryRunService` takes the user session. No route, schema or stored data changes.
