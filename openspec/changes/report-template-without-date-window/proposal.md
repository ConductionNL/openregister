# A report template can render without a date window

## Why

Every report template render narrows its objects on a date property, `_created` when the template names none. Some objects have no date of their own: a ledger line in shillinq belongs to a fiscal period through `periodId`, and its posting date sits on its transaction. A trial balance over such lines either loses every line booked outside the render's window or has to be rendered over an artificial range, and a schedule's relative periods (previous month, quarter) cannot express "this fiscal period". Found while moving shillinq's trial balance onto the engine (ConductionNL/shillinq#4285). Story: ConductionNL/openregister#21551.

## What changes

- `dateField: none`, on a template or on one section, renders without a date window: `ReportPeriod::narrow` leaves the filter as it is, so every object the filters and the reader's rights select is counted.
- A section without a date window refuses the options that need a date (`compareWithPreviousPeriod`, `compareWithPreviousYear`, `years`, `interval`, a `series` section) before anything is read (`ReportDateWindow`).
- A scheduled template report runs such a template with its stored parameters; its stored period narrows nothing.
- The report-templates schema and `docs/Features/report-template-periods.md` describe it.

## Out of scope

A date read through a relation (the transaction's posting date on a line) as the date property. That is a larger change to the section query and can be its own story when an app needs it.
