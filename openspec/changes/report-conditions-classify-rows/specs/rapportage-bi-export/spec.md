# Delta: rapportage-bi-export

## MODIFIED Requirements

### Requirement: The system MUST support configurable report templates
Report template sections MUST be able to count objects that meet a condition, classify every object under the first rule it matches, and list objects as rows, so that reports such as on-time publication, overdue cases and document lists are template configuration rather than app code. A condition MUST accept the comparisons `<`, `<=`, `>`, `>=`, `=` and `!=` between fields, numbers, quoted text and `TODAY`, the tests `IS NULL` and `IS NOT NULL`, and `AND` and `OR` with brackets. `TODAY` MUST be the calendar day of the render date in the instance time zone, resolved once per render. A comparison with an empty side MUST be false.

#### Scenario: Count objects that meet a condition against today
- **GIVEN** a template whose data source holds objects with a `deadline` date and an empty or filled `doneAt` date
- **WHEN** a metric section counts with the condition `doneAt IS NULL AND deadline < TODAY`
- **THEN** only objects without `doneAt` whose deadline lies before the render date MUST be counted
- **AND** the operators `<`, `<=`, `>`, `>=`, `=`, `!=`, `IS NULL`, `IS NOT NULL`, `AND` and `OR` (with brackets) MUST be accepted

#### Scenario: Compare two fields of the same object
- **GIVEN** objects with `doneAt` and `deadline`
- **WHEN** a metric section counts with the condition `doneAt <= deadline`
- **THEN** an object MUST be counted only when both fields are filled and `doneAt` is on or before `deadline`

#### Scenario: Classify every object under one label
- **GIVEN** a `classify` section with ordered rules, for example `on time`, `late`, `not done`, `overdue`, `no deadline`, and an `otherwise` label
- **WHEN** the template renders
- **THEN** each object MUST be counted under the first rule it matches, or under `otherwise`
- **AND** the counts per label MUST add up to the number of objects in the data source
- **AND** the section MUST be able to be grouped by a field, giving the label counts per group and a percentage per label

#### Scenario: List objects as rows
- **GIVEN** a `rows` section with columns `title`, `category`, `deadline`, `doneAt` and the label of a `classify` section, a sort and a row limit
- **WHEN** the template renders as csv, xlsx, ods, html and pdf
- **THEN** each object in the data source MUST be one row with exactly those columns, in the chosen order, cut at the limit with the limit named in the output

#### Scenario: Rights apply to counts and rows
- **GIVEN** a user who may read only some objects of the schema
- **WHEN** that user renders the template
- **THEN** objects the user may not read MUST be neither counted nor listed
