# Design: example-set-status-holds-the-day

- `ExampleSetProfiles::statusOf()` takes the install day and adds `stampedAt` = start of install day + 2 days.
- `writeStatus()` passes `stampedAt` as the status time stamp to `StatusService::setStatus()`; a status without it is
  stamped now, as before.
- Nextcloud's check (`StatusService::processStatus`, `UserStatusMapper::clearStatusesOlderThan`) is
  `status_timestamp < now - 15 min`, so a stamp in the future keeps the status as written until that moment + 15 min.
- A real sign-in of a cast person still sends heartbeats; a heartbeat only replaces a status that is older or of
  lower priority, so a seeded `online` stays `online`.
- Alternative considered: making the presence widgets read the message instead of the status. Rejected: it changes
  every app's presence semantics for real users to fix seed data.
