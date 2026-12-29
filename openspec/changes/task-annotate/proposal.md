# A terminal task can be annotated with metadata

## Why
A consuming app that keeps its records on engine tasks learns some facts after the task closed. Dossiq's consultation is answered (the advice task completes) before the case worker processes the advice, and `closed` needs `metadata.processedAt` on the task. The edit verb only loads open tasks, so nothing can write that key. Ruben decided on 29 Dec 2026 (ConductionNL/dossiq#10899, option a) that the engine gets an annotate verb for terminal tasks.

## What changes
- A new verb `annotate` on `TaskManagerInterface` and the task service merges metadata keys into a completed, cancelled or otherwise terminal task. Its state does not move.
- It takes metadata only, with the edit's merge (a key set to null is removed) and the edit's refusal of the engine's own keys.
- The requester or an administrator may annotate. The engine knows no case, so the case's handlers are the task's requester, the same rule as cancel.
- An open task is refused with a conflict: it is edited instead.
- The change and its `annotate` audit entry are written in one transaction.

## Story
ConductionNL/openregister#21406. Builds on the metadata merge of ConductionNL/openregister#21288.
