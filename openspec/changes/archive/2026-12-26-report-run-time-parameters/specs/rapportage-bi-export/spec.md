## ADDED Requirements

### Requirement: Report templates MUST accept run-time parameters bound into their filters
A template MAY declare `parameters` (`name`, `type` of string, integer, number, boolean or date, `required`, `default`). A filter value of the form `{"$param": "<name>"}` in the data source or in a section is replaced by the typed value at render time. A value MUST NOT be spliced into text.

#### Scenario: Parameter bound into a filter
- GIVEN a template with parameter `caseType` used in its data source filter
- WHEN it renders with `caseType=X`
- THEN only objects of case type X are counted

#### Scenario: Missing or invalid parameter
- GIVEN a required parameter
- WHEN a render omits it or passes a value of the wrong type
- THEN the render is refused with a message naming the parameter

#### Scenario: Scheduled run with parameters
- GIVEN a scheduled run of the template
- WHEN the schedule stores parameter values
- THEN each run uses them
