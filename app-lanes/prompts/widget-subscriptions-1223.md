# Lane widget-subscriptions-1223: dashboard widgets follow a subscription pattern, so one change updates every widget that shows it

Repositories: ConductionNL/launchpad (base `main`), ConductionNL/nextcloud-vue (base `development`) for the shared store/event part. Write `Refs #n`, never `Closes`. Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. No AI trailers. Kill processes by PID only. Spec first (an openspec change in launchpad, plus nc-vue if the mechanism lives there), then build.

Ruben, 23 Dec 2026, screenshot of the Vandaag board on cloud.conduction.nl (launchpad 1.2.0-beta.20): "If I check a task as done in the Mijn taken widget it should also disappear from the Vandaag eerst widget. Overall widgets should follow a subscription pattern."

Today each widget fetches its own data once and only refreshes itself: ticking "Gherson en Johan bij dossiq betrekken" or "check op readyness keepiq" in Mijn taken leaves it listed in the banner's "Vandaag eerst" list (and its count) until a page reload.

## Change
- One client-side subscription mechanism for widgets: a widget subscribes to the data sources it shows (e.g. tasks of the current user, a register/schema object collection, calendar events, mail), and any write through a widget (complete a task, take on a ticket, change status) publishes a change for that source. Every subscribed widget on the board refreshes or patches its own view: lists drop or update the item, stat counts and the banner's sentence ("Je hebt 36 open taken en 0 klanttickets die op jou wachten") recount.
- Build it once, generically, where every widget type can use it (nc-vue store/event layer or launchpad's widget host), named by what it does. Use existing pieces first: OpenRegister object events / `@nextcloud/event-bus` / the object store the apps already use. Optional server push (notify_push or polling with the existing refresh interval) for changes made outside the board is a second step: spec it, build it if cheap.
- Every widget type that shows data declares its sources: today-first (Vandaag eerst), task list, object-list, stat, calendar, mail, nc-widget where it can. A widget showing a source it does not get events for keeps its current refresh.
- Same board, same issue, include if the cause is shared: the banner says "0 klanttickets die op jou wachten" while the Klanttickets stat beside it shows 1 open on your name. Both must count the same thing from the same source.
- Also on the screenshot (small, fix if in reach): the Weer card's location line "Amsterdam" is clipped under the card title.

## Tests and verify
vitest: completing a task in one widget removes it from another widget's list and updates both counts without a refetch of unrelated widgets; unsubscribe on widget unmount (no leaks); the banner and Klanttickets stat agree. Full vitest + lint + check:strict with the base merged in (launchpad's known flaky specs: run them alone before calling them red). Screen recording or before/after screenshots in the PR body.

## Hand back
`READY launchpad#<pr> [nextcloud-vue#<pr>] widget-subscriptions-1223 <one line>` in COORDINATOR-QUEUE.md; QUESTION if a design choice is Ruben's.
