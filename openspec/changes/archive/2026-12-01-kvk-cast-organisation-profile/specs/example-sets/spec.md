## ADDED Requirements

### Requirement: A cast value may hold a day relative to the install day

A value that is exactly one `{{cast:key.path}}` placeholder MUST have the placeholders inside the quoted value filled,
in lists and maps at any depth. A placeholder inside a quoted cast value that quotes the cast again MUST stay as
written and MUST be reported as a gap.

#### Scenario: an officer list copied from the cast carries real dates

- GIVEN a cast organisation `firm` whose `officers` holds `{"name": "Sanne", "since": "{{date:-21}}"}`
- AND the install day is 2026-10-13
- WHEN a fragment declares `"officers": "{{cast:firm.officers}}"`
- THEN the object's `officers` is `[{"name": "Sanne", "since": "2026-09-22"}]`
- AND no gap is reported

#### Scenario: a cast value that quotes the cast is a gap

- GIVEN a cast entry whose `loop` holds `["{{cast:sanne.bsn}}"]`
- WHEN a fragment declares `"{{cast:firm.loop}}"`
- THEN the value is `["{{cast:sanne.bsn}}"]` as written
- AND `{{cast:sanne.bsn}}` is reported as a gap
