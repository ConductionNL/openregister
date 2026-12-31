# schema-vocabulaire Specification

## Purpose

The keys a schema property may carry beyond JSON Schema, published so forms and extending apps can discover them, and the refusals that keep each declaration honest.

## Requirements

### Requirement: A property may declare where its values come from (REQ-VOC-030)

A schema property MAY carry `x-openregister-property-source` naming a provider,
optionally what to ask it and how its answer is used. The key SHALL be published
in the property vocabulary. A declaration naming no provider, naming a provider
that is not an identifier, or carrying a mode the platform does not know SHALL be
refused when the schema is saved, naming the property. The mode SHALL default to
`live`. A property carrying both this key and `x-openregister-object-source`
SHALL be refused.

#### Scenario: a field bound to a registry

- **GIVEN** a property declaring a provider and the mode `live`
- **WHEN** the schema is saved
- **THEN** it is accepted
- **AND** the key appears in the published vocabulary
- @e2e exclude a save and a vocabulary read with no screen of their own; asserted by phpunit:Service\Schemas\PropertySourceDeclarationTest::testEveryDeclaredModeIsAccepted (a declaration with a provider and the mode `live` is accepted) and phpunit:Service\Schemas\PropertyVocabularyTest::testThePropertySourceKeyIsPublishedNowThatItIsDefined (`x-openregister-property-source` is in the published property vocabulary)

#### Scenario: a binding with nothing to ask

- **GIVEN** a property declaring the key with no provider
- **WHEN** the schema is saved
- **THEN** it is refused, naming the property
- @e2e exclude a save refusal with no screen of its own; asserted by phpunit:Service\Schemas\PropertySourceDeclarationTest::testADeclarationWithNoProviderIsRefused (a declaration with a mode and no provider is refused, the message naming the property path `/bedrijf`)

#### Scenario: a mode nobody knows is not a guess

- **GIVEN** a property declaring a mode the platform does not know
- **WHEN** the schema is saved
- **THEN** it is refused rather than read as the default
- @e2e exclude behaviour with no screen of its own, asserted by the unit test; asserted by phpunit:Service\Schemas\PropertySourceDeclarationTest::testAModeNobodyKnowsIsRefused

#### Scenario: the two source keys are not interchangeable

- **GIVEN** a property carrying both source keys
- **WHEN** the schema is saved
- **THEN** it is refused, because one binds a field and the other a whole schema
- @e2e exclude a save refusal with no screen of its own; asserted by phpunit:Service\Schemas\PropertySourceDeclarationTest::testCarryingBothSourceKeysIsRefused (a property with both `x-openregister-property-source` and `x-openregister-object-source` is refused, naming the property and both keys) and ::testTheOtherKeyAloneIsIgnored (the control)
