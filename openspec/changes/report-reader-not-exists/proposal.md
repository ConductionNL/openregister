# Proposal: report-reader-not-exists

## Why
A dashboard card built as a report template cannot count "open voting rounds I have not voted in yet": a condition can compare a field with the reader (`ME`), but cannot say that no related object of the reader exists.

## What changes
A condition accepts `NOT EXISTS <schema>(<link> = id [AND <condition>])`. `<link>` is the property of the related schema that holds the id of the counted object. The extra terms are an ordinary condition over the related object: they may use `ME`, `TODAY` and relation paths such as `participant.user = ME`. The test is true for an object that no readable related object points at while meeting those terms.

The related objects are read once per section, with the reader's rights, and reuse the relation paths of #17167. A related object the reader may not read is not seen; a schema the reader may not read refuses the render, as elsewhere.

## Out of scope
`NOT EXISTS` inside classifier rules or `rows` conditions, brackets or `OR` inside the test, and a link to a field other than the counted object's id.
Story: ConductionNL/openregister#23588, split from ConductionNL/openregister#22077. Depends on #23587 (`ME`).
