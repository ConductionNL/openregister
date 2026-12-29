# Own audit activity

## Why

Humaniq's day timeline (humaniq#2028) shows an employee the objects they opened and changed during one day. OpenRegister holds those entries, reads included, but offers no in-process way to read one user's own entries. The timeline is monitoring of an employee, so the way in must take exactly one user id and have no way to ask for anyone else.

## What changes

- A contract `OwnAuditActivityInterface` with `isEnabled()` and `entriesOf(userId, from, until)`, bound in OpenRegister's container.
- The implementation reads the audit rows whose actor is exactly that user, in the given time range, oldest first, at most 5,000 rows.
- When audit trails are switched off, `entriesOf` throws `AuditTrailsDisabledException` and `isEnabled()` answers false, so the caller can report the source as missing.
- No route, controller or API.

## Out of scope

- Reading the entries of other users, or of everyone.
- Resolving an object's title from its register when the stored change does not name one (the title is then empty).
