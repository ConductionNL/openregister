# Delta: rapportage-bi-export

## ADDED Requirements

### Requirement: A report condition can test that no related object of the reader exists
A condition MUST accept `NOT EXISTS <schema>(<link> = id [AND <terms>])`. It MUST be true for an object when no related object of `<schema>` that the reader may read points at it through `<link>` and meets `<terms>`. `<terms>` MUST be evaluated like any condition over the related object, including `ME` and relation paths. The related objects MUST be read once per section, with the rights of the reader.

#### Scenario: Count the open rounds the reader has not voted in
- **GIVEN** open voting rounds, votes that point at a round and a participant, and participants that point at a Nextcloud user
- **WHEN** a section counts rounds with the condition `status = 'open' AND NOT EXISTS vote(round = id AND participant.user = ME)`
- **THEN** it MUST count exactly the open rounds the reader has not voted in
- **AND** a round the reader voted in MUST be left out

#### Scenario: A reader without a participant
- **GIVEN** a reader with no participant object, or a render without a signed-in user
- **WHEN** the same section renders
- **THEN** every open round MUST count, because the reader has no vote in any of them

#### Scenario: Only readable objects decide
- **GIVEN** votes the reader may not read
- **WHEN** the section renders
- **THEN** the count MUST be computed only from objects the reader may read
- **AND** a schema the reader may not read MUST refuse the render, as for every other section

#### Scenario: A malformed test is refused
- **GIVEN** a `NOT EXISTS` test without a `<link> = id` term, with two of them, or with an empty term
- **WHEN** the template is saved or rendered
- **THEN** the condition MUST be refused with a message naming the schema
