# Proposal: an empty listed row has no value in an averaged section

## Why
`ReportSectionRows::withListedRows()` gives a listed row that no object carries the value 0. For a count or a sum that is right. For avg, min and max it reads as a real figure: there is nothing to average, so the row has no value. Found by dd-7 in the review of #21652.

## What changes
`ReportSectionRows::listedBy()` reads the section's rows and metric. For avg, min and max a listed row without objects gets the value `null`, which the writers already show as empty; for count, sum and a section without a metric it stays 0. The grouped, pivot, vocabulary and status-history paths pass the section.

Story: ConductionNL/openregister#21680.
