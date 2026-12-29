# The settings statistics overview becomes a report template on the engine

## Why

The settings dashboard reads `GET /api/settings/stats` (and its alias `/api/settings/statistics`). `SettingsService::getStats()` counts the figures itself with its own SQL. That is report code of the app's own, next to the report engine that already computes, exports and schedules figures. Ruben asked on 25 Dec 2026 that openregister's own platform reports move onto the engine too (epic ConductionNL/.github#1208, OR-3).

## What the overview reports today

`getStats()` answers four blocks:

- `warnings`: objects without an owner, objects without an organisation, audit trails without an expiry, search trails without an expiry, expired audit trails, expired search trails and expired objects.
- `totals`: objects, audit trails, search trails, configurations, organisations, registers, schemas, sources, webhook logs and deleted objects.
- `cache`: the object cache's own statistics.
- `system`: the PHP version, memory limit and maximum execution time.

## Decisions

1. **The report figures move; the system facts do not.** `warnings` and `totals` are counts over stored data, so they become the template `settings-statistics-overview`. `cache` and `system` describe the running process, not stored data. They are not report figures and the engine has no source for them, so they stay as a small system-facts answer on the settings route.
2. **What the engine cannot count yet gets an engine source, not app code.** The engine reads two sources today: `objects` (one register and one schema per section) and `auditTrail`. The overview needs three more things, each built as its own engine story before the template can carry it:
   - objects across every register and schema of the instance (an instance-wide `objects` section, still limited by the reader's rights);
   - the search trail as a data source (`searchTrail`), as the audit trail already is;
   - counts of the configuration entities (configurations, organisations, registers, schemas, sources, webhook logs) as a data source (`entities`).
   None of these is moved into a register: they are platform tables, and a data source reads them where they are, as `auditTrail` does.
3. **Deliberate differences from the old code.** The engine counts what the reader may read, so a non-administrator who could open the template sees their own counts, where the old route answered only to administrators. A failing count is an error from the engine render, not a block of zeros.

## What changes

- The template `settings-statistics-overview` in `lib/Settings/report_templates_register.json`, with one section per figure, once the three engine sources exist.
- A parity test that renders the template on a fixture and compares every figure with `SettingsService::getStats()`.
- The settings dashboard reads the engine render. `GET /api/settings/stats` answers the system facts only, and `getStats()`'s counting code is removed with its tests.

## Impact

- `lib/Service/SettingsService.php` (the counting part of `getStats()`), `lib/Controller/SettingsController.php` (`stats`, `getStatistics`), `src/store/settings.js` (the stat loader).
- The report engine in `lib/Search/Service/Reporting/`: three new sources, each in its own story.
- Tracking story: ConductionNL/openregister#17194.
