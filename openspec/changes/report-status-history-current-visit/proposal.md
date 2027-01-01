# Report status history: the current visit

## Why

The status history counts only finished visits, so the time per status of a case that is still open, or of a closed case's last status, is missing. The Dossiq process mining screen moving onto the report engine (ConductionNL/dossiq#10441) needs the time per status to match what users see on the case today.

## What changes

`statusHistory` can be given as a map with two more options: `includeCurrent` counts the status an object is in now as one more transition (empty `to`), and `endField` names a date field of the object that ends that status, so a closed case's last status runs to its end date and an open one runs to the moment the report renders. Without the options nothing changes.

## Impact

`ReportSectionSource` (two read-only properties), `ReportStatusHistory` (`transitions` takes an optional end, new `endOf`), the template documentation and unit tests.
