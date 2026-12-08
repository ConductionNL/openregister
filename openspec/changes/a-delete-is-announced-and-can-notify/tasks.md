# Tasks: a-delete-is-announced-and-can-notify

- [x] 1.1 `ObjectDeletedEvent::asSoft()` and `isSoft()` (the constructor is unchanged); `ObjectEventGate::softDeleted()` announces a soft delete.
- [x] 1.2 `DeleteObject::softDelete()` announces the delete with `soft: true` after the update and the audit entry.
- [x] 1.3 `ObjectCleanupListener`, `NotificationDedupePruneListener`, `TranslationProjectionListener` and the `HandlesObjectDeletion` listeners (watchers, read state, content reports) skip a soft delete.
- [x] 2.1 `deleted` notification trigger: validator, listener (inline, `soft` in the context), registration, subject `object_deleted` (en, nl), docs.
- [x] 3.1 Unit tests: soft delete dispatches the soft event; the gate passes `soft`; the prune listeners skip soft and prune permanent; the notification listener dispatches `deleted` inline; the validator accepts `deleted`.
- [ ] 3.2 Live check of #4054 (a `deleted` rule notifies on a UI delete, the `created` rule is the control) and a restore keeping notes and watchers.
