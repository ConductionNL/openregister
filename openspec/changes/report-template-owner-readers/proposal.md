# Report templates are read only by their owner and listed readers

## Why
planninq moves every saved report onto a `report-templates` object and copies its owner and readers onto it (ConductionNL/planninq#1776, design D3 of `task-reports-on-engine`). The `report-templates` schema declared no `authorization` block and none of those properties, so every signed-in user could list, read and render a template. Moving a private saved report onto the engine would have made it readable by everyone.

## What changes
- `report-templates` declares four properties: `owner` (a user id), `shared` (`private` or `readers`), `readers` (user ids) and `readerGroups` (group ids).
- The schema gets an `authorization` block. A template is read by its owner; when `shared` is `readers`, also by the users in `readers` and the members of the groups in `readerGroups`. A template without an `owner` (one an app ships, such as the woo annual report) stays readable to every signed-in user. Administrators read everything, as everywhere in OpenRegister.
- Writing follows the owner: a template with an owner is updated and deleted by its owner (and an administrator); one without an owner keeps today's rule, any signed-in user. Creating stays open to every signed-in user.
- Rendering (`POST /api/reports/generate`) and the scheduled export already load the template with the caller's rights, so they apply the same rule as the list. No code change is needed there.
- The schema keeps accepting properties it does not name, such as `x-planninq-display` on a section or a list under `dataSource.filters`.

Out of scope: sharing to an organisation, and a screen for editing who reads a template.
