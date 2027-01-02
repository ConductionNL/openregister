# The hardening report as a report template on the engine

## Why

The hardening report (`GET /api/hardening/report`, REQ-IHC-006) is assembled by its own code in `HardeningReportService::report()`. Ruben decided on 25 Dec 2026 that openregister's own platform reports move onto the report engine, so their figures are computed, exported and scheduled in one place (story #17190, epic ConductionNL/.github#1208). The engine reads objects, the audit trail and (with `report-search-trail-source`) the search trail. It cannot read the hardening controls.

## What changes

- **The controls are read where they are.** The security controls are live platform settings (password policy, session lifetime, rate limits, brute-force state, origins, upload ceiling), not register data. Copying them into a register would publish a second value that can drift from the enforced one, which REQ-IHC-006's "the published number is the enforced number" forbids. So the engine reads them through a new data source, `hardeningControls`, which asks `HardeningReportServiceInterface::controls()` at render time. The control catalogue, the floors and the comparators stay where they are: they also guard every change to a control.
- A report template may set `dataSource.type` to `hardeningControls`. The source has no period: every render reads the controls in force at the render moment, and a template's period is ignored for it.
- Its sections:
  - `rows` lists one row per control with the fields the report carries today (`id`, `title`, `category`, `source`, `unit`, `value`, `floor`, `comparator`, `state`, `meetsFloor`, and `note` when set), in the catalogue's order.
  - `total` counts controls; with `filters: {meetsFloor: false}` it counts the failing controls.
  - Filters may name `meetsFloor`, `state`, `category`, `source` and `id`. Any other filter, a grouping or another section type is refused with 400.
- Only administrators render such a template, as only they read `/api/hardening/report` today.
- openregister's register configuration ships the template `hardening-report` with three sections: all controls, the failing controls, and the count of failing controls.
- `GET /api/hardening/report` keeps its route and its response shape (`generated`, `meetsAllFloors`, `failing`, `controls`, `observed`) for existing callers, and answers from the engine render of `hardening-report`. `observed` (brute-force state, throttled surfaces, origins, address allowlists, whether the password policy runs) is posture detail, not a figure; it stays on the route, read from `HardeningPosture`.
- `HardeningReportService::report()` and its golden test are removed; `controls()` stays as the data source's reader.

## Impact

- `lib/Search/Service/Reporting/`: a `ReportHardeningControls` section reader, `ReportSectionSource::TYPES`, the generator's source dispatch (through `ReportTrailSources` once `report-search-trail-source` merges).
- `lib/Settings/` register configuration: the `hardening-report` template.
- `lib/Controller/HardeningController.php`: `report()` renders the template.
- `lib/Service/Hardening/HardeningReportService.php`: `report()` and `observed()` move or go.
- Deliberate differences from the old output: none in the figures. `generated` becomes the engine's render moment.
- Tracking story: ConductionNL/openregister#17190.
