# Design: export row grants for a filtered list

## D-1 Decide on the grant, filter on the row

The gate keeps deciding before a row is read (export-as-its-own-right D-1). For a
no-object ask on the read fallback it asks one more question: does the caller hold
a `read` rule with a `match` condition whose group the caller is in? If so, the
export is held, and the row filter that `searchObjects(_rbac: true)` already
applies for `read` decides which rows go in the file.

Why this widens nothing: the export endpoint's row fetch is the same RBAC-filtered
search the list page uses. Under the fallback, `export` IS `read` (D-2 of
export-as-its-own-right), so a caller who may read rows X, Y may export rows X, Y.
An unconditional read grant already exports every row today; this only stops a
conditional one from exporting nothing.

## D-2 Only on the fallback

When a schema declares `export` with a `match` rule, the gate would admit the
caller but the rows would be filtered by `read`'s rules, not `export`'s. Rather
than make the row fetch verb-aware now, that case keeps refusing (fail closed).
Making the fetch filter by the effective export verb is a follow-up when a
consumer declares such a rule.

## D-3 Deny rules still win

An enforced deny (conditional or not) on `read` is applied by the row fetch as
today; an unconditional deny on the export verb still refuses up front. The gate
change only touches the "no unconditional grant, some row grant" branch.

## D-4 Empty file, not a refusal

A caller whose row grant selects no rows gets a file with only the header row,
the same as an unconditional reader exporting an empty filter.

## D-5 The list path opts in

`ExportRightService` cannot see how its caller reads the rows, and not every export path reads
them as the caller: a scheduled profile run reads with no session. So the hold is a separate
method, `refusalForFilteredList()`, that only the list export endpoint asks; `refusalFor()` and
`refusalForUid()` keep refusing a row-grant holder. The bulk export actions handle one row per
step and pass that row, so the named-object path (REQ-EXP-002) decides them per row.
