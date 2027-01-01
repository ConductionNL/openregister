## Why

A flow's "Send a notification" step about a stored object reaches the person,
but clicking it does nothing: no link and no "View" action. The notifier links
to an object only when the notification names its register, schema and uuid,
and the flow sender handed it a reference with the uuid alone. Dossiq's
transition notifications (a case offered for initialling, a case put on the
college agenda) run through this step, so the person cannot open the case
from the bell.

## What Changes

- `FlowSendItem::objectReference()` also reads the register and schema from the
  item's `@self` envelope (and the uuid and name from it when the flat keys are
  absent).
- With all three known, the existing notifier sets the notification link and
  the primary "View" action: the owning app's detail page from the deep link
  registry (dossiq: `/apps/dossiq/cases/{uuid}`), else OpenRegister's object view.
- An item without an envelope behaves as before: no object link.

## Impact

- Affected specs: `flow-messaging-nodes` (one added requirement).
- Affected code: `lib/Service/Flow/FlowSendItem.php`.
- Generic: every app whose flows notify about a stored object gets the link.
