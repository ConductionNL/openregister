# Explode keeps the record without its list

## Why

`openregister.explode` with `keepRecord` (the default) copied the whole item onto every element, the exploded list included. A Jira issue with 300 comments became 300 items each carrying all 300 comments: the run grows with the square of the list's length, and the run log with it. Found by integriq's configuration packages (engine finding 21 of `integrations-as-flow-configuration`, integriq #4995).

## What changes

- The copy an exploded element starts from leaves out the exploded list (the value at `path`). Each element still carries its own entry under `as`.
- New config key `keep`: a list of field paths (`settings`, `facts.caseUuid`). When set, only those fields of the item come along. It is edited in the JSON pane.
- `keepRecord: false` is unchanged: only the entry is carried.

## Impact

- `ExplodeNode` only. A flow that read the whole list back from an exploded element (none in the fleet's packages) has to read it before the explode step.
