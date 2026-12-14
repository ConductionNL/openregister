# Proposal: lifecycle-actions-contract

## Why

A consuming app that takes a side effect it cannot take back before a lifecycle move (asking a trust service to sign, sending a letter) has to know first whether the move is allowed. Today the only way to ask is the transitions endpoint or OpenRegister's internal `TransitionEngine`, so dossiq keeps its own copy of the beschikking transition table (`StateMachineService`, gate 23 rule 5, ADR-005). dossiq's `decision-lifecycle-on-the-register` declares the table on the register; to delete its copy it needs to ask OpenRegister.

## What changes

- New kernel contract `Kernel\Contracts\LifecycleActionsInterface::availableActions(string $objectId): array`, the same answer `GET /api/objects/{id}/transitions` gives the client (read permission checked, static, provider and graph modes).
- `TransitionEngine` implements it; `FlowWiring` binds it.
