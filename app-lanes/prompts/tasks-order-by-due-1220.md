# Lane tasks-order-by-due-1220: task widgets show what is due first

Repositories:
- ConductionNL/launchpad (base `main`): the Mijn taken object-list placement, the Today-first ("Vandaag eerst") source, and the templates/seed.
- ConductionNL/openregister (base `main`): the `nc-task` virtual schema and `TaskService` (sorting and paging of the session user's VTODOs).
- ConductionNL/nextcloud-vue (base `development`) only if the list widget re-sorts.

Write `Refs #n`, never `Closes`.

## Ruben's report (20 Dec 2026, cloud.conduction.nl, Launchpad 1.2.0-beta.11, openregister 2.2.0-beta.4)
"I would expect the task lists to show imminent tasks or ones with a due date before tasks without, and I do have tasks with a todo date in the environment."

Measured from his screenshots:
- Mijn taken shows five undated tasks: "Gherson en Johan bij dossiq …", "check op readyness keepiq", "Siddi Wouter (TNO R&D) op…", "publiccode suport op forgejo", "opvolgen school".
- "Vandaag eerst" shows the first three of those, each labelled "Taak".
- In Nextcloud Tasks, list "Ruben prive takenlijst voor kerst" has "Kaasfondue bestellen" due "morgen om 13:00" (21 Dec 13:00). It appears in neither widget.

## Work
1. **Find where the order is lost**:
   - `TaskService::userTasksByDue` sorts by `due` with `strcmp`, and undated tasks go last via a `9999-12-31` fallback.
   - Check whether the widget path uses that order: the `nc-task` source, a paging step before the sort, a default `_order` (created or updated), or a due value in another format (`20261221T130000Z` vs ISO) that makes `strcmp` wrong.
   - Check also whether the calendar "Ruben prive takenlijst voor kerst" is in scope for the session user's task list at all.
2. **Rule, for every task widget** (Mijn taken, Vandaag eerst, and any tasks list):
   - open tasks only;
   - past due first;
   - then due soonest;
   - then tasks without a due date (stable, for example by priority then created);
   - a due date in the user's time zone.
   Also make the order explicit in the template/seed, or the default of the task source, not an accident of storage order.
3. Show the due moment on the row where there is one. "morgen 13:00", in the same format as the Tasks app, not monospace. The widget-lines lane removes the bare "…" after the checkbox; do not add another placeholder.

## Verify
Full PHPUnit + vitest + lint (and jest if nc-vue changes) with main/development merged in, plus `vendor/bin/hydra-gates --scope-to-diff --base origin/main`. Then live in a Nextcloud 35 with tasks in two lists, some with and some without a due date (one past due, one tomorrow, one next week, three undated): both widgets list them past due, then tomorrow, then next week, then undated. Do not release; the laptop releases and deploys.

## Hand back
`READY <repo>#<pr> ... tasks-order-by-due-1220 <one line>` + `MEASURE PLEASE` in COORDINATOR-QUEUE.md. Kill processes by PID only.
