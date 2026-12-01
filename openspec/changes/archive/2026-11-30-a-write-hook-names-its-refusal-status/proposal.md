---
kind: code
depends_on: []
---

# Proposal: a-write-hook-names-its-refusal-status

## Why

A listener that stops `ObjectCreatingEvent` or `ObjectUpdatingEvent` may say why in its errors. On a
delete, OpenRegister already answers the `errors.status` such a hook names
(`ObjectsController::hookDeleteRefusal()`): a row still referenced is a 409, not a 422. On a create or
update it ignored that status and always answered 422.

Reported by live-integriq-1 (29 Nov 2026 17:52Z): integriq's identifier guard refuses a second object
with an identifier another object already holds and asks for 409. The caller got 422, which tells it
to fix a payload that has nothing wrong with it.

## What changes

A create or update stopped by a hook answers the status the hook names in `errors.status`, when that
is a whole number from 400 to 499. Anything else, or no status, keeps the 422. A hook can therefore
never turn a refusal into a success or a server error. The body is unchanged. A held change (202, or
409 while one is pending) still answers as before, because it is checked first.
