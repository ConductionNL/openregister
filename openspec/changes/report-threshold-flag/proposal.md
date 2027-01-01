# Proposal: report-threshold-flag

## Why
A grouped section with `conditionalShare` gives each group its share, but a report or an n8n workflow still has to compare every share with a limit itself. The limit is an app setting (for example the late-share limit of a consultation report), so the engine reads it and flags the groups that cross it. Story ConductionNL/openregister#23814.

## What changes
- A section with `conditionalShare: true` accepts `threshold: {app, key, default}`.
- At render, each group carries `aboveThreshold` (true when its share is above the threshold) and the section carries `threshold: {app, key, value}`, the value it used.
- The setting is read through `IAppConfig`. Only settings listed in the OpenRegister setting `report_readable_settings` (a JSON list of `app.key` entries) can be read; a template naming any other key is refused when it is saved, and again when it renders.

## Out of scope
The task-store read of the consultation report and the late-share option (separate stories).
