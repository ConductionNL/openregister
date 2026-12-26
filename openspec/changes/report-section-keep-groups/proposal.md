## Why

An app that reports "people who completed every lesson" needs the report engine to keep only the groups whose figure reaches a value, such as the number of current lessons. Today a grouped section keeps every group, so the app counts them itself.

## What changes

- A grouped section may declare `keep: {atLeast, atMost}`. Each bound is a number or the key of a `total` section.
- The named total is computed first, through the same ordering as `within`.
- `GROUPS(key)` counts the groups a section kept.

## Impact

Templates without `keep` render as before. Builds on report-distinct-count (#17261) and report-section-within (#17263).
