# A report section may be limited to the members of another section

## Why

hermiq's AI literacy report derives its AI Act article 4 status from the people who used an agent in the last 90 days: of those people, how many completed every lesson (ConductionNL/hermiq#2657). The people come from one schema (agent sessions) and the completions from another. A report section today counts within its own register and schema only, so the engine cannot limit one section to the people another section found, and the status stays app code.

## What changes

- A `grouped` section MAY name `within: <key>`, the `key` of another `grouped` section of the same template. Its groups are then limited to the group keys of that section: a person who is not in `recentUsers` does not appear.
- The limited section's data carries `withinCount`, the number of keys of the named section, so a reader and a threshold have the size of the set.
- A `metric` section MAY use `WITHIN(<key>)` in its expression for the size of a named section's set, and `GROUPS(<key>)` for the number of groups a limited section kept. A threshold level then reads the share, for example `GROUPS(complete) / WITHIN(recentUsers) * 100`. An empty set gives no value, which the levels read as none, not an error.
- The template generator renders a named section before the sections that name it, whatever their order in the template. A `within` that names no section, a section that is not grouped, or a cycle is refused when the template is read, before any data is read.

## Impact

Templates without `within`, `WITHIN` or `GROUPS` render exactly as before: the section order only changes when a section names another. Each section still counts with the caller's read rights, so a person the caller may not read is in neither set.

Story: ConductionNL/openregister#17263 (split from #17210), epic ConductionNL/.github#1208.
