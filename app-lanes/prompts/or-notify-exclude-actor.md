# Lane or-notify-exclude-actor (coordinator, 19 Dec 2026)

Follow accounts/WORKER.md for identity, branches, PR rules and pushing. Decision: COORDINATOR-QUEUE.md `coordinator DECISION ... cov-pw-planninq 11:57:00Z QUESTION` (19 Dec).

Problem: planninq spec tasks::assignment-notification-sent says assigning a task to YOURSELF MUST NOT notify you, but OpenRegister's x-openregister-notifications always notifies a field recipient, also when that user is the actor who made the change (verified NC35+PG, OR main). Trigger `condition`s (lib/Notifications/Service/Notification/NotificationTriggerMatcher.php) only compare field values, never the actor, so planninq cannot express it.

Work:
1. openregister (branch `feature/notifications-exclude-actor` from main, one PR to main): add an OPT-IN recipient flag `excludeActor: true` to the x-openregister-notifications recipient entry. Default false: existing rules behave exactly as before. When true, the user who triggered the event (the actor of the object save) is removed from that recipient's resolved user list before sending. Update the schema/annotation validation (NotificationAnnotationCheck and friends) so the key is accepted, the docs of the dialect (ADR-031 / docs) and add PHPUnit tests: actor removed when flag true, kept when false/absent, other recipients unaffected. Run phpcs/phpunit on the touched files (composer route in WORKER.md). Open as non-draft when green; READY line in COORDINATOR-QUEUE.md.
2. planninq (one PR to main, branch `feature/assignment-no-self-notify`): set `excludeActor: true` on the task-assignment notification recipient in its register JSON. It may land after (1); until (1) is on OR main the key must be harmless (check the validator does not reject unknown keys; if it does, keep the planninq PR draft until (1) merges).
3. Then the waiting test on planninq branch `feature/cov-task-assignment-notification` (cov-pw-planninq) can be finished by that lane: append a NOTE for cov-pw-planninq in the queue when both merged.

Finished when the openregister PR is merged (or READY and waiting only on the merge) and the planninq PR is open; then create accounts/done/or-notify-exclude-actor.
