## ADDED Requirements

### Requirement: Every base register schema names its objects

Every schema of the BRP, KVK and BAG mock registers SHALL give its objects a
human-readable name: either the schema declares `configuration.objectNameField`
(a property, a fallback chain or a template over its own properties), or its
objects carry one of the common name properties (`naam`, `name`, `title`,
`label`, `titel`). A unified-search hit on such an object SHALL be titled by
that name, not by the object's uuid.

#### Scenario: A branch is found by its trade name

- **GIVEN** a `vestiging` object with `eersteHandelsnaam` "Bakkerij De Gouden Korst"
- **WHEN** a user searches "Gouden Korst" in the top bar
- **THEN** the Open Register hit is titled "Bakkerij De Gouden Korst"

#### Scenario: A person is titled by their full name

- **GIVEN** an `ingeschreven-persoon` with voornamen "Sem", voorvoegsel "de" and geslachtsnaam "Bruijn"
- **WHEN** the object is saved
- **THEN** its name is "Sem de Bruijn"
- **AND** a person without a voorvoegsel is named without a double space

#### Scenario: An address is titled as an address

- **GIVEN** a `nummeraanduiding` at Oudegracht 12a, 3511 AB Utrecht
- **WHEN** the object is saved
- **THEN** its name is "Oudegracht 12a, 3511 AB Utrecht"
