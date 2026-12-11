## Why

A normal delete in OpenRegister is a soft delete: `DeleteObject` marks the row
deleted through `MagicMapper::update()`. That announces an update, never a
delete, so everything listening on `ObjectDeletedEvent` (flow triggers,
webhooks, activity, the search index, ContextChat, metrics, the aggregation
cache) only ever ran for a permanent delete (#4299, point 1). Apps had to
detect "`_deleted` went from empty to set" inside update events.

On top of that, a schema rule `x-openregister-notifications` with
`trigger.type: deleted` could not work: the notification listener was not
registered for deletes and had no `deleted` branch (#4054). buildiq compiles
"when a record is deleted, send a notification" into exactly that rule.

## What Changes

- `ObjectDeletedEvent` carries `isSoft()`. A soft delete announces it with
  `soft: true` after the row is marked deleted and the delete is audited; a
  permanent delete announces it with `soft: false`, as before.
- Listeners that remove what belongs to an object (notes, tasks and links,
  watchers, read state, notification dedup state, the translation
  projection, the content-report removal note) skip a soft delete: a restored
  object keeps them, and they go when the object is deleted permanently.
- `deleted` is a notification trigger type. The listener dispatches it inline
  (the object cannot be re-read after the delete) with the object as it was
  and `soft` in the context. The in-app subject is "Object "…" deleted".

Not in this change (left open on #4299): a hook's refusal surfacing as a 500,
a content snapshot in the `delete` audit entry, the object folder on soft
delete, and the policy questions in point 5.

## Impact

- Affected specs: `object-events` (one requirement added),
  `notificatie-engine` (one requirement added).
- Affected code: `lib/Event/ObjectDeletedEvent.php`,
  `lib/Service/Object/ObjectEventGate.php`, `lib/Service/Object/DeleteObject.php`,
  `lib/Listener/AnnotationNotificationListener.php`,
  `lib/Listener/ListenerRegistrar.php`, the prune listeners,
  `NotificationTriggerValidator`, `AnnotationNotificationDispatcher`,
  `AnnotationNotifier`, `l10n/en.json`, `l10n/nl.json`.
- Behaviour: listeners on `ObjectDeletedEvent` now also run for a soft delete,
  after the update event the soft delete already fired. A purge of a
  soft-deleted object announces the delete a second time, not soft.
