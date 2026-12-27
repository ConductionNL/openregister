# Proposal: mapping-user-email

## Why

A mapping can go from a person to their account with `resolveUser`, but not back. A flow that writes a case to another system often needs the address that system knows the person by. integriq#5240 writes a case's assignee back to Jira, and Jira finds people by e-mail address (`/rest/api/3/user/search`), while the case holds a Nextcloud account id.

## What changes

- The mapping language gets `userEmail(id)`: the e-mail address of the enabled account with that id, else null.
- It is contributed through the mapping function seam next to `resolveUser`, so the sandbox allowlists it.

## Impact

- `lib/Service/MappingUserResolver.php` (new `email()`), `lib/Listener/MappingUserFunctionsListener.php` (registers it).
- A mapping that does not call `userEmail` renders exactly as before.

Tracking: ConductionNL/openregister#17175.
