# A calendar link may carry public words

## Why

A case page in a portal shows the person the case is about which appointment they have with the
organisation (board kvk/PtStatus, aside "Afspraak": a date tile, "Identiteitscontrole en KVK-nummer",
"30 november, 11.00 uur · KVK-kantoor Utrecht, balie 2", a badge). OpenRegister links calendar events to
objects (`oc_openregister_calendar_links`), but the link only carries the staff's own words ("Afspraak
Fenna Roelofs", "balie 2"), and every read goes through a logged-in user's calendar. A portal reads on
behalf of a resident who has no Nextcloud calendar, and must never show a staff summary or an internal
meeting.

## What changes

- Two nullable columns on the link table, `public_summary` and `public_location`: the words a linked
  event shows to the person the object is about. Null (the default) keeps an event internal, so every
  existing link stays internal.
- An example-set appointment may carry a `public` block `{summary, location?}` that fills them; the check
  refuses a malformed block.
- `OCA\OpenRegister\Service\Calendar\PublicLinkedEvents::forObject(uuid)`: an object's public events
  (`{title, location, start, end}`, earliest first), read from the link table alone, without a user.

## Impact

Generic: any app that links events to objects (dossiq cases, pipelinq tickets) can show a resident the
appointments marked for them. KvK configures it in dossiq's example set (the Fenna Roelofs appointment
gets a `public` block). No existing link, API response or UI changes.
