# KVK demo movie: one business from first mail to moved address

Ruben, 2 December 2026. A recorded Playwright run (MP4, Dutch, short caption per
step) on the local KVK demo of ConductionNL/workspace-demo (`./demo up kvk
--with office`). Every step must work live on the demo; nothing is faked in
the recording.

Decisions (Ruben, 2 Dec): the status is shown in the **PortalIQ business
portal**; documents are edited in **Euro-Office**; the KVK cloud lanes build the
missing app parts; the workspace-demo session (apps-extra-a8) wires the demo
(mail, office, seed, images) and records the movie.

## The flow

1. **Sanne Verhoeven logs in** (Keycloak SSO) and sees an unread mail on her
   start page about a first-time registration of a business (eenmanszaak):
   Bakkerij De Gouden Korst, Fenna Roelofs (BSN 999997002).
2. She **opens the mail** in Nextcloud Mail. The **connections tab** in the
   Mail sidebar (OpenRegister's mail integration) shows the matching
   registration case; she opens the case from there.
3. In **dossiq** she handles the case:
   a. finds the **owner in the BRP** (demo register `brp`) from the case;
   b. checks the **address in the BAG**: it is a real (existing) address
      object, and she sees **which other businesses are registered at that
      address** (from register `kvk`);
   c. adds the **handelsnamen** (trade names);
   d. sets the **SBI codes** (sector codes) and the other registration fields;
   e. **edits a .docx in the case directly** (Euro-Office in the browser), for
      example the registration confirmation letter;
   f. **finishes the case**: the business is registered in the KVK register.
4. She opens the **organisation in the KVK register** and **creates an account
   for that organisation** (the business can now log in to the portal).
5. **Fenna logs in to the PortalIQ business portal** with that account and
   **requests a move** (verhuizing) of the business to a new address.
6. The move request arrives as a **case in dossiq** (handelsregister-mutaties);
   a clerk handles it to the end. **The portal keeps showing the request's
   status**, updating as the clerk moves it through its steps (the movie cuts
   between the two windows).

## What exists and what is missing (2 Dec)

| Step | State |
|---|---|
| 1 mail | GreenMail in workspace-demo PR #10; the registration mail itself is to be written (apps-extra-a8) |
| 2 connections tab → case | dossiq #7754/#7766/#7772 and pipelinq done; **openregister#11598** (right Mail account) pending |
| 3a BRP | exists (register `brp`) |
| 3b BAG + other businesses at the address | **missing**: no BAG demo register; no "other registrations at this address" view |
| 3c/3d trade names, SBI | **check**: handelsregister-inschrijving package; may be missing as case steps/forms |
| 3e edit .docx in case | **missing in KVK demo**: Euro-Office (`office` profile, as La Frankendesk) to be added by apps-extra-a8; dossiq's case files must open in it |
| 3f finish → register entry | **check** |
| 4 account for the organisation | **missing** |
| 5 PortalIQ business portal, login, move request | **missing in KVK demo**; boards exist (design-system #1320, kvk/Pt*) |
| 6 move case + live status in the portal | **check** mutaties package; portal status view **missing** |

## Rules for every build lane

- Procedures are case types, flows and configuration; code is generic and named
  by what it does (no `KvkMoveService`; a generic "address change request"
  capability configured for KVK).
- Pages are manifest configuration over nc-vue widgets; the drawn boards on
  /screens (kvk/Pt*) are the UI canon.
- Fictitious data only. KVK numbers start with 9; BSNs in the 99999xxxx test range.
- Small PRs on `development`, `[skip ci]`, merge on local green; no CI waits.
  No `Co-Authored-By`; `Assisted-by:` trailer. Kill by PID only.
- Bilingual (nl default for KVK, en).

## Hand-back

When a step works on a local stack, say which app versions/commits it needs.
apps-extra-a8 pins them in `demos/kvk/apps.env`, rebuilds the KVK images
(needs C: compacted first) and records the movie with
`tests/movie/kvk-flow.spec.ts` in workspace-demo.
