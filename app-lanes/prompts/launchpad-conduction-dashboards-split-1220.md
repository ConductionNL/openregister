# Lane launchpad-conduction-dashboards-split-1220: a lean Vandaag board plus Sales, Service and Development dashboards

Repositories: ConductionNL/launchpad (seed `data/demo-seed/conduction-boards.json`, template `data/templates/conduction.json`), ConductionNL/design-system (boards under `screens-src/conduction/`). Base `main`. Write `Refs #n`, never `Closes`.

## Ruben's request (20 Dec 2026, on cloud.conduction.nl's Vandaag board, with a marked-up screenshot)
- "Let's drop these widgets which should be covered by their own dashboards." He crossed out, on the main board:
  - the Klanttickets list;
  - Team Dienstverlening;
  - Mijn leads (with its pipeline footer);
  - Van Conduction.
  He kept the KPI row (Klanttickets, Leads, Omgevingen, Issues), Mijn taken and Vandaag.
- "Add a sales, service, and development dashboard."
- "Add the mail widget to the main dashboard."

## Decisions (asked through AskUserQuestion)
- **Vandaag (main):**
  - the KPI row: Klanttickets, Leads, Omgevingen, Issues;
  - Mijn taken;
  - Vandaag (calendar);
  - **Mail**: the Nextcloud Mail app's dashboard widget (unread or important mail), fed through Launchpad's own widget routes, since the Dashboard app is off on cloud.
- **Sales:** Leads KPI, Mijn leads with its pipeline footer (open/weighted), the sales pipeline.
- **Service:** Klanttickets KPI and the Klanttickets list (with its Oppakken/Beantwoorden row actions), Omgevingen KPI, Team Dienstverlening.
- **Development:** Issues KPI and the open issues list (dossiq).
- **Van Conduction** (announcements) goes on all three new dashboards as a narrow strip, not on the main board.
- **Existing boards on cloud:** NO repair-step code (Ruben: "the repair step does not need to be code, you can manually repair cloud.conduction and update the templates"). The laptop coordinator rearranges cloud's boards by hand through the API after the release. This lane only changes the templates and the seed.

## Work
1. Boards first: draw LpToday (lean) and the three new boards in design-system, build them, keep the WCAG gate clean, and merge (the boards are the canon). Widget chrome as everywhere: ⋯ menu top right, view-all links centred in the footer, one hover state.
2. Launchpad: seed and template for the four dashboards and the Mail widget placement, with tests on the shipped template and seed shape. No repair step.
3. Dashboards are configuration: no Conduction-named code. Bump `templateVersion` / `seedVersion`.

## Verify
Full PHPUnit + vitest with main merged in. Live in a Nextcloud 35 with Mail configured:
- the main board shows the KPI row, Mijn taken, Vandaag and Mail;
- the three new dashboards switch from the dashboard switcher.

Do not release; the laptop releases and deploys.

## Hand back
`READY design-system#<pr> launchpad#<pr> launchpad-conduction-dashboards-split-1220 <one line>` + `MEASURE PLEASE` in COORDINATOR-QUEUE.md. Kill processes by PID only.
