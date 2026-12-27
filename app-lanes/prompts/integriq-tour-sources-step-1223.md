# Lane integriq-tour-sources-step-1223: Integriq onboarding step 2 points at a "Bronnen" menu item that does not exist

Repository: ConductionNL/integriq (base `main`; check `<id>` in appinfo/info.xml before assuming the app id). Write `Refs #n`, never `Closes`. Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. No AI trailers. Kill processes by PID only.

Ruben, 23 Dec 2026, screenshot on cloud.conduction.nl: the Integriq dashboard tour, step 2 of 9, says "Een bron is een systeem waarmee je koppelt: een API, een database, een bestandsmap. Er wordt niets verplaatst zolang er geen bron is." with an action "Bronnen openen". But the left menu has no item "Bronnen": it shows Dashboard, Gateway, Koppelingen, Gebeurtenissen, Automatisering, Beheer (each collapsible), then Documentatie, Marktplaats, Functies en roadmap, Geavanceerd. Sources most likely sit inside one of the collapsed groups (Koppelingen or Gateway).

## Change
- Find the tour definition (manifest walkthrough / tour steps) and every step's target. Each step that names or highlights a menu item must point at an item that exists in the current menu: step 2 opens the Bronnen page and, if the item sits in a collapsed group, the tour expands that group and highlights the item. Fix the step text if it names the menu wrong (say where it is, e.g. "onder Koppelingen").
- Walk all 9 steps on a local instance with the current manifest and fix every other step whose target or wording no longer matches the menu.
- Add a test (vitest, or the repo's manifest test) that every tour step's target route/menu id exists in the manifest menu, so a menu change cannot silently break the tour again. If the tour component lives in nextcloud-vue, put the generic check there and list the other apps whose tours fail it in the hand-back.
- Load the `writing` skill for any changed copy (no em-dashes, no Title Case).

## Verify
Full vitest + lint + `composer check:strict` (COMPOSER_PROCESS_TIMEOUT=0) with main merged in. Screenshots of step 2 highlighting the Bronnen item in the PR body.

## Hand back
`READY integriq#<pr> integriq-tour-sources-step-1223 <one line>` in COORDINATOR-QUEUE.md.
