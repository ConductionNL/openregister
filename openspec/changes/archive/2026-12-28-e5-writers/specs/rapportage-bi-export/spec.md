## ADDED Requirements

### Requirement: Every report writer renders a pivot section

A grouped section with `groupBy` and `columnBy` MUST render as a cross table in every export format: csv, xlsx, ods, html and pdf. The section answers its pivot as a table with named columns, and every writer renders that table.

#### Scenario: A pivot renders in every writer

- GIVEN a grouped section with `groupBy` and `columnBy`, and its row and column totals
- WHEN `ReportRenderService` renders csv, xlsx, ods, html and pdf
- THEN each shows the rows, one column per `columnBy` value and the totals

#### Scenario: A pair without objects

- GIVEN a pivot where one (row, column) pair has no objects
- WHEN the section renders
- THEN that cell is 0 for count and sum, and empty for avg, min and max
