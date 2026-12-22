---
kind: code
---

# Proposal: an End node can end only its own path

Engine finding F18 from the `integrations-as-flow-configuration` local integration (lane iafc-or-hygiene, Group C).

## Problem

The End node throws `FlowStop`, so in a flow with several branches the first End that receives items ends every branch, not just its own. Only a sink that declares `exit: true` ends one path. The local integration hit this: a branch that had nothing left to do stopped the branches still working.

## Decision

End keeps ending the whole run by default. Existing flows rely on it: a refusal stop on one guard branch ends the run, and hydra's commit-by-API flow is built that way. A run ended by a clean End keeps the `stopped` success outcome.

An End may declare `scope: "path"`. A clean End with that scope closes only its own path: it passes nothing on and the other branches go on. An error End (`error: true`) always fails the run, whatever the scope, because a failure is never local to a path. Any other scope value is read as `run`.

## Out of scope

- A form field for `scope` in the node editor (finding 35 covers list and choice fields; for now it is set in the JSON pane).
- Changing the default.
