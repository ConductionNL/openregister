# The report engine gives each group the share of a conditional count

## Why

A consultation report shows, per advisory body, how many consultations ran late
against all of its consultations. Dossiq's own report code did that sum; it moves
onto OpenRegister's report engine (ConductionNL/dossiq#10439), whose grouped
section with a `condition` gives only the count of the objects that meet it.
Story: ConductionNL/openregister#23813.

## What changes

- A grouped section with a `condition` may set `conditionalShare: true`. Every
  group then carries `count` (the readable objects in the group),
  `conditionalCount` (those meeting the condition) and `conditionalShare`
  (`conditionalCount / count`, rounded to four decimals, 0 for an empty group).
  `value` stays the conditional count, so ordering and the existing writers are
  unchanged.
- Both numbers are over the objects the reading user may read: the objects come
  through the row reader, which applies the user's rights.
- The option is refused, before anything is read, on a section that is not
  grouped, has no `condition`, or sets `emptyLabel` or `limit` (those merge
  groups into rows with no count of their own).

The JSON output carries all three fields. The HTML, PDF and spreadsheet writers
print a group's key and value, as they do for `share` today, so they show the
conditional count; a column for the share is a later story.
