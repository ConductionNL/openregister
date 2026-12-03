# Zuiddrecht movie: administrative decision-making (Dutch)

Ruben, 3 December 2026. A recorded Playwright run (MP4, Dutch captions) on the
municipality setup of ConductionNL/workspace-demo (`./demo up municipality
--with office --lang nl`), like the KVK movie. Every step works live.

Decisions (Ruben, 3 Dec): the employee is **Lars de Koning** (Beleidsadviseur
verkeer, already in the Zuiddrecht cast); the decision is about **the lighting
of the Lindelaan cycle path** (ties in with the existing Woo request on that
cycle path, the council proposal and the lighting quote); the note is a
**Euro-Office .docx** on the case.

## The flow

1. Lars de Koning logs in.
2. He has a mail from the alderman (wethouder) asking him to prepare a college
   decision on the lighting of the Lindelaan cycle path.
3. From that mail he creates a case ('Nieuwe case vanuit deze e-mail'), of
   case type **College-besluit** (dossiq package `besluitvorming`).
4. He writes a note on the case: a 'collegeadvies' document, written in
   Euro-Office in the browser.
5. The college of B&W takes a dossiq decision on the case in its meeting; that
   closes the case and records the decision (besluit).

## Demo side (workspace-demo session)

- The alderman's mail in Lars's mailbox (demos/zuiddrecht/mail).
- `occ dossiq:package:install besluitvorming` in the Zuiddrecht seed.
- Euro-Office in the Zuiddrecht setup (`--with office`).
- The movie script and the recording.

## App side (cloud lanes), please hand back what each needs

1. **The alderman in the cast**: a fictitious wethouder (name, portfolio
   verkeer/openbare ruimte, mail address) in the Zuiddrecht example set, so the
   mail's sender is a known person and a party on the case.
2. **Case from mail with type College-besluit**: Lars may create a case of
   that type from the Mail panel (group/role access in the Zuiddrecht set).
3. **The note**: a document type/template 'Collegeadvies' on College-besluit
   that Lars can create from the case and that opens in Euro-Office (same route
   as the ministry's 'Nota hoofdlijnen'); or tell me the existing click path.
4. **A walkable path to 'Besluit genomen'**: the minimum, demo-sized path from
   'Voorstel opstellen' through Parafering and the college meeting to a
   recorded decision and a closed case, with which users click what (the
   parafen by Zuiddrecht's existing managers; the decision recorded in the
   college B&W meeting). Generic: procedures are configuration.
5. Hand back: `HANDBACK zuiddrecht-movie <repo>@<sha> <seed calls> <click path>`.

## Rules

As KVK-MOVIE.md: procedures are configuration, code generic; fictitious data;
small PRs on development with [skip ci]; Assisted-by trailer.
