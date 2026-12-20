## 2026-12-20T14:55:18Z cx-1
- Root cause found in openregister: TablesObjectQuery::compare used `null <=> value`, so an ascending due sort put every undated task FIRST; a 5-row widget page then showed only undated tasks and cut 'Kaasfondue' (due tomorrow) off. Fixed (empty value sorts last, either direction) + test: openregister#16495 (DRAFT, branch feature/fix-tasks-order-by-due-20261220, head 365c0add).
- TaskService::sortedByDue itself is fine for null (9999 fallback) but compares format('c') strings with per-calendar offsets: switch to timestamps (strtotime) as a follow-up commit on #16495.
- Not started: launchpad (repo not attached in this run; add_repo ConductionNL/launchpad): check the Mijn taken / Vandaag eerst placements send sort=due (asc) and status open only, set it explicitly in template/seed, and show the due moment ('morgen 13:00') on the row. Then the live NC35 check from the lane prompt, then mark #16495 READY.

## 2026-12-20T15:36:08Z dd-8
- openregister#16495: added commit (TaskService::sortedByDue compares strtotime instants; undated last by priority 1..9 then none) + TaskServiceDueOrderTest. PHPUnit Task|ObjectSource filter 3363 green, phpcs/psalm clean.
- launchpad#4551 (branch feature/fix-tasks-order-by-due-20261220): Mijn taken template/seed already sorts dueDate asc + open only and shows 'morgen' via the date column; Vandaag eerst dropped tasks due after today -> now listed after declared sources, before undated. Spec REQ-TFW-009 updated.
- Live NC35 (sqlite, calendars werk+kerst): API returns past-due, tomorrow, next-week, undated x3; orderFirst on that data picks past-due | tomorrow | next-week. Both READY in queue. Time-of-day on the row ('morgen 13:00') is the nc-vue date widget: left to widget-lines-1220.
