# Design: object-write-templates-nested-fields

- `ObjectWritePayload::build()` recurses through associative arrays in `fields`
  (`buildMap`), so the existing `ObjectWriteTemplate::resolve()` keeps its
  contract (a non-string passes through) for list values and literals.
- `ObjectWriteTypes::cast()` walks the payload against `Schema::getProperties()`,
  recursing into `type: object` properties that declare `properties`. Types
  given as `["integer", "null"]` use the non-null type. An integer that would
  overflow stays text. It runs in `build()`, so the single and the bulk write
  path both get it, as does `payloadFrom`.
- Not cast: arrays of scalars, `format`s, enum matching. The save's validator
  stays the judge of what is valid.
