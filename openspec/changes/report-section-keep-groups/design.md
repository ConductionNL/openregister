## Decisions

- `ReportSectionKeep` holds the rule, so the generator only calls it after a section is computed.
- A bound that names a section must name a keyed `total` section; anything else is refused before data is read. The computing order in `ReportSectionWithin` puts that total first.
- A group whose figure is not a number is dropped when a bound applies.
