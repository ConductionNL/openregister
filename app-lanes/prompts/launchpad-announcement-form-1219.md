# Lane launchpad-announcement-form-1219: the announcement form explains itself and takes several categories

Repository: ConductionNL/launchpad, base `main` (and design-system board LpAnnouncements first if the board draws these fields). Write `Refs #n`, never `Closes`.

Ruben, 19 Dec 2026, screenshots of "Nieuwe aankondiging" (src/dialogs/AnnouncementDialog.vue) on cloud.conduction.nl, four points:

1. **"waarom kan ik deze aankondiging niet publiceren"**: Publiceren is disabled by `busy || titleMissing || endTimeError !== ''`; `endTimeError` comes from `endTimeProblem(publishAt, expiresAt, now)` and "Tonen tot" (`form.expiresAt`, REQ-ANN-001: every announcement has an end time) was EMPTY, but the error text only shows after the field was touched, so the button is disabled without a reason. Fix: prefill "Tonen tot" with a sensible default (publish date or now + 30 days, spec the default) so a new announcement can be published as filled in, and whenever Publiceren is disabled show the reason next to it (e.g. "Vul 'Tonen tot' in" / "De titel ontbreekt"), focusable and announced (aria-describedby on the button).
2. **"Bevestigen vóór is volgens mij ook optioneel"**: the confirm-by date is optional; label it "(optioneel)" like "Publiceren op (optioneel)", do not prefill it unless the board says so, and a read-receipt request without a date stays valid.
3. **"Voorbeeld bekijken als is leeg"**: the person search ("Zoek een persoon") answers "Geen resultaten" for everyone on cloud (15 people reached). Find why (the search endpoint, the minimum query length, the audience filter, or a permission) and make it list the people the announcement reaches; empty audience = the whole instance. Test with a real user.
4. **"Categorie zou eigenlijk een multi select moeten zijn waaraan we kunnen toevoegen met tikken"**: Categorie becomes a multi-select of existing categories that also creates a new one by typing (NcSelect `multiple` + `taggable`, `inputLabel`). The announcement stores a list of categories (convert the existing single string with a repair/migration); the Aankondigingen widget and its category filter read the list.

## Verify and release
Full PHPUnit + vitest with main merged in; a live check on a NC35: fill title + text only, Publiceren enabled with the default end time; preview-as finds a user; two categories, one typed new. Release with the next Launchpad beta.

## Hand back
`READY launchpad#<pr> launchpad-announcement-form-1219 <one line>` + `MEASURE PLEASE` in COORDINATOR-QUEUE.md. Kill processes by PID only.
