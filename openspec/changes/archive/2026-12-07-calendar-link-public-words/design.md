# Design: calendar-link-public-words

## D1. Words on the link, not a flag

A boolean "public" would show the staff summary to the resident. The staff write "Afspraak Fenna
Roelofs"; the resident reads "Identiteitscontrole en KVK-nummer". So the link carries the public words
themselves, and a link is public exactly when it has a public summary.

## D2. Read from the link table only

`CalendarLinkService` reads go through the current user's calendars (CalDAV), which a portal request
does not have. The link table already caches the start, end and location; `PublicLinkedEvents` reads
it through `CalendarLinkMapperInterface::findByObjectUuid` and never opens a calendar. A moved event is
refreshed on the link by the existing inbound sync, which leaves the public words alone.

## D3. Nothing else changes

The columns are not part of `CalendarLink::jsonSerialize()`, so the staff APIs and their goldens stay
as they are. Who may read an object's public events is the caller's decision (dossiq asks only for a
case the portal already proved belongs to the resident).
