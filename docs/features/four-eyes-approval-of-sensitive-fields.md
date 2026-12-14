# Four-eyes approval of sensitive fields

Some fields should never change on one person's word: a supplier's bank account, a payment limit, a person's legal name. OpenRegister can hold a change to such a field until a second person approves it. Until then the record keeps its old value, and the change waits beside it.

## Declaring the gate

A change gate is part of an approval chain in the schema's `x-openregister-approval-chains` block. The chain names who decides (`approvers`, one group per step) and what happens on approval (`onApprove: applyChange`). The `gate.change` entry says which writes it holds.

```json
{
  "x-openregister-approval-chains": {
    "bank-details": {
      "gate": {
        "change": {
          "properties": ["iban", "bic"],
          "on": ["update"],
          "exempt": ["financieel-beheer"]
        }
      },
      "approvers": [{ "role": "financieel-beheer" }],
      "onApprove": "applyChange"
    }
  }
}
```

- `properties`: the fields the gate guards. A write that changes none of them goes through as usual.
- `on`: `create`, `update` or both (default `update` only). A held create keeps its uuid reserved and creates no record until approved.
- `exempt`: groups whose writes are not held, for example the team that approves anyway.

A chain gates either a lifecycle transition or a change, never both. A declaration with both is refused when the schema is saved.

## What the submitter sees

A write that the gate holds answers `202 Accepted` with the key of the pending change:

```json
{ "code": "change-pending", "pendingChange": "pending-1", "object": "<uuid>", "chain": "bank-details" }
```

The record still reads its old values. The whole write is held, not only the gated field, so the change is applied as one.

A second gated write to the same record while one waits answers `409 Conflict` and names the open pending change. Wait for the decision, or ask the approver to reject the first one.

## What the approver sees

The chain starts a task for each step, offered to the step's group. The record page shows the pending change above the record: each changed field with its current value and the value after approval, who submitted it and when, and a link to the open approval task.

The submitter can never approve their own change, even when they are in the approving group. The task refuses their decision with `403` and the separation-of-duties reason.

## The decision

- **Approve**: the change is applied to the record through the normal write path, with validation. The audit trail shows the approver. If the change no longer passes validation (the record changed in a way that makes it invalid), it is not applied; the refusal is logged with the approver and the reason, and the pending change is removed.
- **Reject**: the pending change is discarded. A rejected change never appears on the record. The rejection and its comment stay on the task's audit trail.

## API

| What | Call |
| --- | --- |
| The pending changes of a record | `GET /api/objects/{register}/{schema}/{id}/versions` (keys starting with `pending-`) |
| One pending change merged on the record | `GET /api/objects/{register}/{schema}/{id}/versions/{key}` |
| The open approval tasks of a record | `GET /api/flow-tasks?objectUuid={id}&isTerminal=false` |
| Decide a task | `POST /api/flow-tasks/{uuid}/complete` with `{ "outcome": "approved" }` or `{ "outcome": "rejected" }` |

Spec: `openspec/changes/records-change-held-for-approval`.
