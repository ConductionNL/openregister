# Example-set month dates

## Why

An example set that shows a year of monthly figures (shillinq's Conduction set: one invoice and its payment per month, this year and last, for the Commercial dashboard) has no way to place one row in each calendar month. `{{date:-30}}` counts days, so a row per month skips or doubles a month depending on the install day. `{{date:q-1+14}}` anchors to quarters, so the months inside the current quarter land in the future. And nothing fills a month as `yyyy-mm`, which a period id (shillinq ARInvoice.periodId) needs.

## What changes

- `{{date:m<±n><±d>}}` and `{{datetime:m<±n><±d> HH:MM}}`: the day `d` days after the first day of the month `n` months from the install month. Same shape as the quarter anchor (REQ-EXS-026), with the weekday pin applied after.
- `{{month:m<±n>}}`: that month as `yyyy-mm`.
- A malformed reference does not resolve, so the set is refused as every unresolved placeholder is (REQ-EXS-002).

## Impact

`ExampleSetMoment` (month anchor, `month()`), `ExampleSetValues::otherValue` (the `month` kind). No schema or data change.
