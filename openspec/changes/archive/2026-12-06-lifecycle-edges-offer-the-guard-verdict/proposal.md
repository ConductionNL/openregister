# Lifecycle edges: a refused move is listed blocked

## Why

In the `provider` mode the app answered the available actions itself and
published a move it would refuse as `blocked`, with the reason. dossiq's case
page reads that list (its `stages` widget disables a stage before the click).
When dossiq moved its case status onto the `edges` mode (dossiq change
`case-status-on-the-openregister-edges-lifecycle`), OpenRegister listed the
edges without asking their guard, so every guarded move looked open until it
was clicked and refused. Measured 6 December 2026 on Nextcloud 34 +
PostgreSQL 16: a case homed in another application listed its move as open,
while taking it answered 422 `lifecycle-guard-denied`.

## What changes

- In the `edges` mode, `availableActions()` asks each listed edge's `requires`
  guard (`LifecycleGuardInterface::check()`) for the reader. A refusal marks the
  edge `blocked: true` with the guard's message as `description`.
- New `LifecycleEdgeVerdicts`, reached through `TransitionDispatch` like the
  edge resolver.

## What does not change

Static and graph lifecycles are listed as before. The save path checks every
move exactly as before; the list is a courtesy, the guard on the save path is
the rule. A guard that cannot be asked leaves the edge as listed.
