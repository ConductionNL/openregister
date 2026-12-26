# E5 pivot: a grouped report section groups by two fields

## Why
A cross table such as cases per type and month needs app code today, because a grouped section takes one `groupBy` field only.

## What changes
- A grouped section accepts an optional `columnBy` field.
- With `columnBy`, the section returns a cell per (row, column) pair, a total per row and a total per column, under `pivot`. `groups` keeps one entry per row (its total), so a writer that knows no pivot still renders.
- Without `columnBy` nothing changes.
- A template whose `columnBy` is empty, equals `groupBy`, or sits on a section that is not grouped is refused before anything is read.

Out of scope: the writers rendering the pivot (openregister#17221).
