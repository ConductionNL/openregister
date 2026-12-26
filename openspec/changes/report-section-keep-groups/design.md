## Decisions

- `ReportSectionKeep` holds the rule, so the generator only calls it after a section is computed.
- A bound that names a section must name a keyed `total` section; anything else is refused before data is read. The computing order in `ReportSectionWithin` puts that total first.
- A group whose figure is not a number is dropped when a bound applies.
- `keep` is refused on a section that is not grouped.
- A keyed `total` with no figure counts as 0, so a bound that names it keeps every group with a number.
- `ReportRenderState` holds what a render knows about the sections computed so far (group keys, counts, totals), so the generator stays small.
