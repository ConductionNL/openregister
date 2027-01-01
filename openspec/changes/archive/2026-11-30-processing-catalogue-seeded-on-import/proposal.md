# Proposal: processing-catalogue-seeded-on-import

## Why

OR-PA-2 (`openspec/specs/avg-verwerkingsregister`) says a register import upserts the processing activities an app declares in `x-openregister-processing` by `code`, as drafts, never overwriting an existing activity. `processing-activity-register` task 2.2 left that seeder as a follow-up and the change was archived without it. So an app's declared catalogue never reaches the record of processing: live on 28 Nov 2026 learniq's register (85 schemas declaring 23 activities) imported cleanly and the record held none of them, so a privacy officer's Art. 30 export missed every learniq activity. learniq `governance-processing-record-every-schema` 4.1 waits on it.

## What changes

- `ProcessingCatalogueSeeder` reads `x-openregister-processing` on every register and schema of the configuration, at the top level and under `configuration`, from two shapes: the `activities` list OR-PA-2 names, and a block that is itself one entry because it carries a `code` (the shape apps ship today). Each code is written once per import, in status `concept` (draft). A code the record already holds is never touched.
- Dutch and English field names are both read (`naam`/`name`, `doelbinding`/`purpose`, `rechtsgrond`/`legalBasis`, `dataCategories`/`personalDataCategories`, `betrokkenen`, `ontvangers`, `bewaartermijn`/`retentionPeriod`/`retentionReference`); `public-task` reads as `public_task`; a legal basis outside the record's vocabulary is left empty; a retention that is a sentence rather than a period goes into the description.
- `ImportHandler` calls it after the schemas and registers are written (optional setter, like the selectielijst seeder); the result carries `processingActivities` {created, kept, failed}; a failure never stops the import.

## Out of scope

- Organisation scoping of seeded activities (they are written without an organisation, as the opencatalogi seed step does; `findByCode` is instance-wide).
- The save-time 422 validator of OR-PA-2 (task 2.1, still partial).
