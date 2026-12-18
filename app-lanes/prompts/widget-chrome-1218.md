# Lane widget-chrome-1218: one chrome for every widget (⋯ menu, footer link, actionable rows, one hover)

Ruben, 18 Dec 2026, verbatim: "For ALL widgets i would always expect the top right corner to be the ⋯ menu and the 'All tasks / Alle taken' etc. link to be centered in the footer. I would expect the ⋯ menu to contain the default menu items (bug report, documentation etc) but also widget specific actions (like create task). I would expect every widget to be actionable (eg task to have a checkbox so that they can be completed from the widget)." And: "Mouse over of the kpi cards should be the same as on the other widgets." He approved the boards and the menu order (widget actions first) the same day.

## Canon (read in full first)
design-system main (merged #1571 at 36bf6a9):
- `screens-src/conduction/WidgetChrome.dc.html` and `WidgetChrome.buildmap.md` (shared build map, per part the existing prop/slot with line refs and what is missing)
- `screens-src/officeeu/WidgetChrome.dc.html` and `WidgetChrome.buildmap.md` (set deltas)
The boards are the UI canon: amend the spec to the board, not the other way round.

## Step 1: the OpenSpec change (nextcloud-vue, base `development`)
`openspec/changes/widget-chrome/` with proposal, design, tasks and spec deltas, from the build map's nine additions:
1. `menuActions` manifest key (resolved like `headerActions`), drawn in CnActionsMenu's `#primary-items` + separator; menu order: widget actions, Vernieuwen, Widget aanpassen, Widget verbergen, separator, Documentatie / Functie aanvragen / Probleem melden.
2. "Widget aanpassen" and "Widget verbergen" menu items emitting `configure` / `hide`, wired in CnDashboardPage.
3. `headerLink.placement` defaults to `footer`, centred; CnObjectListWidget / CnTasksWidget hand their "see all" link to the wrapper. Nothing else in the header's right corner.
4. `content.rowCheck` + a `check` column type in CnDataTable (done state, leave animation, 6 s undo toast, role=status).
5. Inline row action `variant: primary` and a `patch` action type.
6. CnCalendarWidget `content.joinAction`.
7. Empty cells render '' by default (CnCellRenderer.applyBuiltinFormat and the aggregate fallbacks), `emptyValue` stays opt-in; relative dates within the week, today/overdue classes.
8. One hover/focus rule on `.cn-widget-wrapper--interactive` (CnWidgetRenderer sets it on widgets with rows or links); kpi-card.css drops its own border/shadow hover.
9. nl label "Probleem melden"; menu trigger label "Acties voor {title}".
Every scenario gets an @e2e or vitest reference per the gates.

## Step 2: build it (same repo, same or follow-up PRs)
Vitest per addition, full vitest + lint once, docs for `menuActions`, `rowCheck`, `joinAction`. Merge per the nextcloud-vue integration rules and publish the dev build.

## Step 3: consumers
- Launchpad (`main`): the conduction-boards and officeeu-boards seeds use the new keys (Mijn taken: `rowCheck` on `nc-task` status → completed through OpenRegister, `menuActions` "Nieuwe taak"; Klanttickets: Oppakken/Beantwoorden; Vandaag: joinAction), bump nc-vue, and a repair step that moves existing boards' header links to the footer default (do not touch explicit settings).
- thematiq (`main`): drop the Conduction token override's own widget `section:hover` rule so only the wrapper rule draws hover (the build map names it).

## Verify
A live Nextcloud 35 with Launchpad: complete a task from Mijn taken (row leaves, undo works, the VTODO is STATUS:COMPLETED), open the ⋯ menu on three widget types, hover a KPI card and a list widget. Screenshots in the PR bodies. Compare with the boards.

## Hand back
`READY nextcloud-vue#<pr> launchpad#<pr> thematiq#<pr> widget-chrome-1218 <one line>` and `MEASURE PLEASE` in COORDINATOR-QUEUE.md; the laptop measures against the boards before the consumers merge. Kill processes by PID only.
