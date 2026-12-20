# Lane widget-polish-1220: menus for every reader, calm cards, honest numbers

Repositories:
- ConductionNL/nextcloud-vue (base `development`): CnWidgetWrapper, CnKpiCard/stat, CnObjectListWidget/CnTasksWidget.
- ConductionNL/launchpad (base `main`): stat widget, templates `data/templates/conduction*.json`, seed.
- ConductionNL/design-system: boards `screens-src/conduction/LpToday`, LpSales, LpService, LpDevelopment.

Write `Refs #n`, never `Closes`.

## Ruben's feedback (20 Dec 2026, cloud.conduction.nl, signed in as a staff member, Launchpad 1.2.0-beta.10, nextcloud-vue 2.312.0-dev.151)
1. "Widgets on cloud are missing their ⋯". As staff, Ruben sees no ⋯ on the KPI cards, Mijn taken, Vandaag or E-mail. Measured as an admin, every card had "Acties voor …" at rest.
   - Find why a reader loses the menu. Ruben's dashboard is the admin template "Vandaag" (`add_only`) or a published group dashboard (`view_only`, reader layer).
   - Likely suspects: the menu renders only when there are edit actions, or only for the editable/working copy.
   - The menu always shows for every reader. The default items (report a bug, documentation, …) are always there, and the edit items only when the reader may edit.
2. "The checkboxes have an unnecessary blue square around them, pushing them out of their column size." The Mijn taken row checkbox sits in a filled square box wider than its column. Draw the bare checkbox, no box, inside its column.
3. "Widgets should only show the orange hex if they require an action (task past due, new email, etc.)". The orange hex before each card title shows always today.
   - Show it only when the card has something that needs action. Each widget declares that condition:
     - tasks: one past due;
     - mail: unread;
     - tickets: new or past due;
     - calendar: an event starting soon.
   - No other card shows it.
4. "What do the — do in task stats, unclear; if it is data we should show 'No …' whatever it is." The trailing "—" on every Mijn taken row is an empty value (probably the due date). Show nothing, or the right words ("Geen deadline"), never a bare dash. Check the other list widgets for the same dash.
5. "If a card has a secondary number we should do 68 / 8 with the / behind in the lower size." The stat card's sub-count (Omgevingen "68 8 met een storing") reads as "68 / 8": the main number large, then "/ 8" in the smaller size, and the caption under it.
6. "For the klanttickets, issues and leads we should show the / amount for past due." Those three KPI cards get a past-due sub-count with the same "/ n" form.
   - Each source's past-due rule is configuration in the template, not code. Use the schema's own deadline field: ticket SLA/due, issue due, lead expected close date passed.
   - Show the sub-count only when it is above 0.
7. "The dashboards should get more specific icons." The dashboard switcher shows the same generic grid icon for Sales, Service and Development, and a house for Vandaag.
   - Give each shipped template an icon that says what it is (for example chart/handshake for Sales, headset/lifebuoy for Service, code/bug for Development; pick from the icon set the switcher already uses).
   - The laptop sets the same icons on cloud's dashboards by hand (no repair step).

## Rules
- Widget chrome stays as agreed: ⋯ top right, view-all centred in the footer, one hover state.
- Ruben's standing rule: no repair-step code for cloud. Templates, seed and components only; the laptop applies the template changes on cloud by hand after the release.
- Board first in design-system for 3, 5, 6 and 7. Keep the WCAG gate clean: the hex is decorative or has a text equivalent, and the "/ n" reads well to a screen reader ("68, waarvan 8 met een storing").

## Verify
- nextcloud-vue: full jest + lint.
- launchpad: full PHPUnit + vitest + lint, with main/development merged in.
- Live in a Nextcloud 35, as a non-admin member reading an admin template AND a published group dashboard: ⋯ on every card, bare checkbox, the hex only where action is needed, no bare dashes, "/ n" sub-counts.
- Do not release. The laptop runs the nc-vue dev build pin, releases and deploys.

## Hand back
`READY nextcloud-vue#<pr> launchpad#<pr> design-system#<pr> widget-polish-1220 <one line>` + `MEASURE PLEASE` in COORDINATOR-QUEUE.md. Kill processes by PID only.
