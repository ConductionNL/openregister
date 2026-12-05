## Context

`ObjectSearchResultFormatter::titleOf()` titles a unified-search hit by the
object's `title`, else its `@self` name, else its uuid. The name is hydrated on
save by `MetadataHydrationHandler` from the schema's
`configuration.objectNameField`, else from the first of `naam`, `name`,
`title`, `label`, `titel` that the object carries. `ConfigurationFields::validate()`
checks a declared field or template against the schema's properties on import.

## Decisions

- **Configure, do not widen the fallback list.** Adding `geslachtsnaam` or
  `eersteHandelsnaam` to the generic candidate list would name objects of
  unrelated schemas by a surname or a trade name. The schema says what names
  it, which is what `objectNameField` is for.
- **A person reads as first names, prefix, surname.** The template renderer
  collapses the gap an empty `voorvoegsel` leaves.
- **An address reads as street, number and letter, postcode and place.** The
  `huisnummertoevoeging` is left out: the renderer cannot omit its separator
  when it is empty, and the postcode already makes the address unique.
- **`verblijfsobject` and `pand` read as their BAG identification.** They have
  no human name; the 16-digit identification is what a BAG user searches by
  and is better than a uuid.

## Risks

None at runtime: an existing object is renamed on its next save or on the
re-import the version bump triggers.
