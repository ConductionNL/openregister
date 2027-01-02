# Delegations screen

## Why
A delegation request could only be answered through a notification button or a raw API call (openregister#16716). When the notification is cut off, nobody can answer or revoke. The backend endpoints exist; there is no screen.

## What changes
- A manifest page `/delegations` shows "Awaiting my answer", "Over me" and "Held by me" from `GET /api/delegations`.
- Allow and Deny answer a request; Revoke posts straight away; a confirmation needs a library change.
- The notification of a request opens the page with `?request=<uuid>`.

## Out of scope
- The administrator filter on `actingAs`: the page filters only offer a fixed select, so it needs a text filter in the library first.
- Highlighting the request named in `?request=`: the record list has no selected row.
- A confirmation for Revoke: needs the record list to pass the row to a modal row action.
