## RENAMED Requirements

- FROM: `### Requirement: The DI anonymise path MUST substitute each entity using the stable `[<TYPE>: <entity_id>]` placeholder format`
- TO: `### Requirement: The DI anonymise path MUST substitute each entity using a scope-local `[<TYPE>: <number>]` placeholder format`

## MODIFIED Requirements

### Requirement: The DI anonymise path MUST substitute each entity using a scope-local `[<TYPE>: <number>]` placeholder format

`DocumentProcessingHandler::anonymizeDocument` MUST substitute each detected entity occurrence with a placeholder of the form `[<TYPE>: <number>]`, where:

- `<TYPE>` is a **localized label** for the entity's `entityType` in the acting user's language (see the localization requirement below), e.g. `PERSON`/`PERSOON`, `ORGANIZATION`/`ORGANISATIE`.
- `<number>` is a **scope-local sequence number** — an integer assigned `1, 2, 3, …` by order of first appearance of the entity within the active anonymisation **scope**. It MUST NOT be the global `openregister_entities.id` (`e.id`).
- Whitespace MUST be exactly one space between the colon and the number.

The global entity id (`e.id`, looked up via `EntityRelationMapper::findEntityIdsByValueForFile($fileId)`) MUST be retained as the INTERNAL identity key — it is how the implementation knows that the same person detected in file A and file B is the same logical entity. The scope-local number is computed by TRANSLATING that internal `e.id` to a per-scope sequence number when the emitted placeholder is built; the catalogue, detection, and dedup behaviour are unchanged.

The emitted number MUST never be a cross-scope linking key. The hard rule is: the counter is never global, never carried across dossiers, never carried across separate publications.

Fallback: when an entity in the substitution map has no matching row in `openregister_entities` for the file (an edge case for DI callers that bypass the standard detection path), the implementation MAY use the caller-supplied `key`, or else a per-call 8-character UUID fragment, as `<number>`. This is not stable across calls but preserves the placeholder shape. Implementations SHOULD log a warning when this fallback is invoked.

#### Scenario: Placeholder uses a scope-local number, not the global entity id

- **GIVEN** an `openregister_entities` row with `id=7`, `value="Jan Jansen"`, `type="PERSON"`
- **AND** an anonymise run in which "Jan Jansen" is the first distinct entity to appear
- **WHEN** `DocumentProcessingHandler::anonymizeDocument` runs for that scope
- **THEN** every occurrence of "Jan Jansen" MUST be replaced with `[PERSON: 1]` (the scope-local number), NOT `[PERSON: 7]`
- **AND** the internal `e.id=7` MUST still be used to recognise that this is the same logical entity as any "Jan Jansen" detected elsewhere

#### Scenario: Sequence numbers are assigned by order of first appearance within the scope

- **GIVEN** a scope in which the first distinct entity to appear is "Jan Jansen" (`e.id=7`), the second is "Acme B.V." (`e.id=12`), the third is "Den Haag" (`e.id=3`)
- **WHEN** the anonymise pass runs
- **THEN** "Jan Jansen" MUST map to number `1`, "Acme B.V." to `2`, "Den Haag" to `3`
- **AND** the emitted placeholders MUST be `[PERSON: 1]`, `[ORGANIZATION: 2]`, `[LOCATION: 3]` (in the acting user's language) regardless of the underlying `e.id` values

#### Scenario: Stable placeholder uses the entity catalogue id

- **GIVEN** an `openregister_entities` row with `id=7`, `value="Jan Jansen"`, `type="PERSON"`
- **AND** an `EntityRelation` referencing that entity on a file
- **WHEN** `DocumentProcessingHandler::anonymizeDocument` runs for that file with `{ text: "Jan Jansen", entityType: "PERSON" }`
- **THEN** the catalogue id `7` MUST be the key under which the run records the emitted placeholder
- **AND** the emitted number MUST be the scope-local number translated from that id, not the id itself

#### Scenario: Re-anonymising the same file is byte-identical

- **GIVEN** a file whose anonymised output was produced via this path at time T₁
- **WHEN** the same file is re-anonymised at time T₂ with the same entity catalogue state, the same scope and the same acting-user language
- **THEN** the anonymised output at T₂ MUST be byte-identical to the output at T₁
- **AND** every placeholder MUST carry the same scope-local number it had at T₁

#### Scenario: Missing entity row falls back to per-call UUID fragment

- **GIVEN** a DI caller passes an entity `{ text: "Jane Doe", entityType: "PERSON" }` with no `key` that does NOT correspond to any row in `openregister_entities` for this file
- **WHEN** the anonymise path runs
- **THEN** the placeholder MUST follow the shape `[<TYPE>: <8-char-hex>]`, with the localized type label and a UUID v4 fragment as the number
- **AND** the value MUST still be replaced, so no original text remains

## ADDED Requirements

### Requirement: The placeholder TYPE label MUST be localized to the acting user's language

The `<TYPE>` segment of the placeholder MUST be a label translated to the **acting user's UI language** via `IL10N`, drawn from the enumerated entity-type set (`PERSON`, `ORGANIZATION`, `LOCATION`, `EMAIL_ADDRESS`, `PHONE_NUMBER`, `DATE_TIME`, `IBAN_CODE`, and the other recognised types). The labels MUST be registered as translatable strings (`l10n/`), with Dutch translations provided. An entity type NOT in the enumerated set MUST fall back to its raw label (no translation, no error). The same localized label MUST be used for every occurrence within a run so the document stays internally consistent.

#### Scenario: Dutch instance emits Dutch type labels

- **GIVEN** the acting user's language is Dutch (`nl`)
- **AND** "Jan Jansen" (type `PERSON`) is the first distinct entity in scope
- **WHEN** `DocumentProcessingHandler::anonymizeDocument` runs
- **THEN** the placeholder MUST be `[PERSOON: 1]` (localized label + scope-local number), NOT `[PERSON: 1]`

#### Scenario: English (or default) instance emits English labels

- **GIVEN** the acting user's language is English (or a language with no translation for the type)
- **WHEN** the anonymise pass runs
- **THEN** the placeholder MUST use the English/base label, e.g. `[PERSON: 1]`

#### Scenario: Unknown entity type falls back to its raw label

- **GIVEN** a detected entity whose `entityType` is not in the enumerated translatable set (e.g. a backend-specific custom type)
- **WHEN** the placeholder is built
- **THEN** the raw `entityType` string MUST be used as the label unchanged, and no error is raised

### Requirement: Per-document scope is the default and assigns numbers within a single anonymise run

When no dossier scope signal is supplied, the anonymise pass MUST use **per-document** scope: the scope-local counter restarts for each file / each anonymise run, numbering the distinct entity ids encountered within that single file's run. Per-document scope MUST NOT consult or write any cross-file numbering store — the numbering is computed entirely within the single run.

#### Scenario: Per-document scope is the default

- **GIVEN** an anonymise call with no dossier scope signal
- **WHEN** the pass runs
- **THEN** the scope-local numbering MUST be computed within that one file's run only
- **AND** no persisted cross-file numbering store MUST be read or written

#### Scenario: The same person gets independent numbers in two separate per-document runs

- **GIVEN** "Jan Jansen" (`e.id=7`) appears as the first entity in file A and as the second entity in file B
- **AND** each file is anonymised in its own per-document run
- **WHEN** both runs complete
- **THEN** file A's placeholder for Jan Jansen MAY be `[PERSON: 1]` and file B's MAY be `[PERSON: 2]`
- **AND** the number MUST NOT be the same across the two files merely because the underlying `e.id` is the same

### Requirement: Within a single document the numbering MUST be consistent

Within one document/run the same logical entity (same `e.id`) MUST always resolve to the same scope-local number on every occurrence, for readability. This MUST hold for all variants of one entity (full name, surname-only, etc.) — they share one number, as they already share one `e.id`.

#### Scenario: Same entity, same number throughout one document

- **GIVEN** "Jan Jansen" (`e.id=7`, variants `["Jansen", "Jan"]`) appears five times in one document
- **WHEN** the document is anonymised
- **THEN** every one of the five occurrences (regardless of which variant matched) MUST be replaced with the SAME placeholder `[PERSON: <n>]`

### Requirement: Per-dossier scope is opt-in and consistent across the folder's files

When the caller supplies a dossier scope signal (`scope="dossier"` plus a stable `dossierKey`), the anonymise pass MUST use **per-dossier** scope. A folder IS the dossier. The scope-local number for a given logical entity (`e.id`) MUST be CONSISTENT across ALL files belonging to that `dossierKey`: every per-file anonymise call within one dossier MUST yield the same number for the same entity, regardless of which file is processed or in what order. The counter MUST restart between dossiers (different `dossierKey`) and MUST never be global.

The per-dossier number MUST be derivable identically from any of the dossier's files (the design defines this as a deterministic recomputation over the dossier's stored entities under a fixed order — no cross-call stored counter). The numbering MUST NOT be carried across separate publications: a dossier is the disclosure unit.

#### Scenario: Same person gets the same number across files in one dossier

- **GIVEN** `scope="dossier"`, `dossierKey="D1"`, and "Jan Jansen" (`e.id=7`) appears in file A and file B, both under dossier D1
- **WHEN** file A is anonymised, then file B is anonymised (in either order)
- **THEN** file A's placeholder for Jan Jansen MUST be the dossier-local number (e.g. `[PERSON: 1]`)
- **AND** file B's placeholder for Jan Jansen MUST be the SAME dossier-local number (`[PERSON: 1]`), however the implementation derives it

#### Scenario: The counter restarts between dossiers

- **GIVEN** "Jan Jansen" (`e.id=7`) is number `1` in dossier `D1`
- **WHEN** a different dossier `D2` is anonymised in which Jan Jansen appears as its second distinct entity
- **THEN** Jan Jansen's placeholder in `D2` MUST reflect `D2`'s own sequence (e.g. `[PERSON: 2]`), independent of his `D1` number
- **AND** no number MUST be carried from `D1` into `D2`

#### Scenario: The number is never global and never crosses publications

- **GIVEN** any anonymise run, per-document or per-dossier
- **WHEN** the placeholder is emitted
- **THEN** the number MUST NOT be derived from a counter that spans more than the active scope (the single document, or the single dossier)
- **AND** there MUST be no code path that reuses a number across separate dossiers or separate publications

### Requirement: Scope-local numbering MUST be stable and reproducible within a fixed scope

Within a fixed scope **and a fixed output language** the numbering and labels MUST be idempotent: re-running the redaction on the same input with the same scope and the same acting-user language MUST produce the same placeholders, and therefore byte-identical output (the grondslagen-summary report's traceability invariant, restated for scope-local numbers + localized labels). For per-document scope, number stability follows from the deterministic order-of-first-appearance assignment over the same file content. For per-dossier scope, it follows from the deterministic recomputation over a FIXED dossier file+content set; if the dossier's set of files or extracted entities changes, the dossier is re-ranked on the next run (numbers are final once all dossier files are extracted).

Because the emitted number changes from the global `e.id` to a scope-local number AND the TYPE label changes with the acting user's language, output produced BEFORE this change — or under a different language — is NOT byte-identical to output produced AFTER it (or under another language) for the same file. This is the deliberate **BREAKING** change. Stability is guaranteed only within a fixed scope and fixed output language under the post-change format.

#### Scenario: Re-anonymising the same document is byte-identical

- **GIVEN** a file anonymised under per-document scope at time T₁
- **WHEN** the same file is re-anonymised under per-document scope at time T₂ with the same content
- **THEN** the output at T₂ MUST be byte-identical to the output at T₁
- **AND** every placeholder MUST carry the same scope-local number it had at T₁

#### Scenario: Re-anonymising a file within an unchanged dossier reproduces the numbers

- **GIVEN** file A under dossier `D1` was anonymised, with Jan Jansen as dossier-local number `1`
- **WHEN** file A is re-anonymised under `scope="dossier"`, `dossierKey="D1"`, with the dossier's files and extracted entities unchanged
- **THEN** Jan Jansen MUST again receive `[PERSON: 1]` (recomputed identically over the unchanged dossier)
- **AND** the output MUST be byte-identical to the prior run

#### Scenario: Post-change numbers differ from pre-change global-id numbers (BREAKING)

- **GIVEN** a file whose pre-change anonymised output used the global entity id (e.g. `[PERSON: 7]`)
- **WHEN** the file is anonymised after this change under any scope
- **THEN** the placeholder number MUST be the scope-local number (e.g. `[PERSON: 1]`), which MAY differ from the pre-change global id
- **AND** this difference is expected and MUST NOT be treated as a regression

### Requirement: A detection may be masked in part, with the form set per entity type (REQ-PIS-010)

The substitution map SHALL allow, per entity type, either the placeholder (the default) or a mask form read from the file setting `anonymisation.maskForms`: `first` with `n` (keep the first n characters, mask the rest with `*`), `last` with `n` (keep the last n), `email-local` (mask the local part of an address, keep `@` and the domain), or `generalise` (a date to its year, a Dutch postcode to its four digits). A mask that would leave the whole value or more than half of its characters visible SHALL fall back to the placeholder. An unknown form or an `n` below 1 SHALL be refused with 400 when the setting is saved. `PdfTextReplacer` and the office replacers SHALL emit the masked value verbatim.

#### Scenario: an IBAN keeps its last four characters
<!-- @e2e exclude Substitution map unit; covered by PHPUnit MaskFormTest::testLastFourOfAnIban. -->

- **GIVEN** `anonymisation.maskForms` sets IBAN to `last` with n 4
- **WHEN** a PDF containing `NL91ABNA0417164300` is anonymised
- **THEN** the output text reads `**************4300` at that place

#### Scenario: an e-mail address keeps its domain
<!-- @e2e exclude Substitution map unit; covered by PHPUnit MaskFormTest::testEmailLocalPartIsMasked. -->

- **GIVEN** EMAIL set to `email-local`
- **WHEN** `j.jansen@gemeente.nl` is anonymised
- **THEN** the output reads `********@gemeente.nl`

#### Scenario: a short value is never half shown
<!-- @e2e exclude Substitution map unit; covered by PHPUnit MaskFormTest::testAMaskThatWouldRevealTooMuchFallsBack. -->

- **GIVEN** PHONE set to `last` with n 4
- **WHEN** a detected value of six characters is anonymised
- **THEN** the placeholder is emitted instead of a mask

#### Scenario: a mask form is set from the file configuration page
- **GIVEN** an administrator on the file configuration page
- **WHEN** they choose `last`, 4 for IBAN and save
- **THEN** the next anonymised document masks IBANs that way

### Requirement: The placeholder carries the exception ground where it applies (REQ-PIS-011)

When an occurrence's `EntityRelation::$bases` holds one or more grounds, the emitted placeholder SHALL be `[<TYPE>: <n>; <ground>, ...]` in the stored order, and a masked value SHALL be followed by ` [<ground>, ...]`. When `bases` is empty or null the placeholder SHALL be unchanged. The ground SHALL be the identifier stored on the relation, printed without lookup. The residual check and `PdfTextReplacer::collapseAdjacentDuplicatePlaceholders()` SHALL parse the extended form. The ground SHALL be printed in every output mode: PDF, DOCX, ODT and plain text.

#### Scenario: a withheld name shows its ground in the delivered file
- **GIVEN** a detected PERSON whose relation holds bases `["5.1.2e"]` on a Dutch instance
- **WHEN** the document is anonymised and the officer opens the output
- **THEN** the text at that place reads `[PERSOON: 1; 5.1.2e]`

#### Scenario: no ground, no change
<!-- @e2e exclude Substitution map unit; covered by PHPUnit PlaceholderGroundTest::testNoBasesKeepsThePlaceholder. -->

- **GIVEN** a relation with `bases` null
- **WHEN** it is anonymised
- **THEN** the placeholder is `[PERSOON: 1]`

#### Scenario: the residual check still sees a leak
<!-- @e2e exclude Residual parser unit; covered by PHPUnit PlaceholderGroundTest::testTheResidualCheckParsesTheExtendedForm. -->

- **GIVEN** an output holding `[PERSOON: 1; 5.1.2e]` and one unreplaced occurrence of the name
- **WHEN** the residual check runs
- **THEN** the unreplaced occurrence is reported and the placeholder is not
