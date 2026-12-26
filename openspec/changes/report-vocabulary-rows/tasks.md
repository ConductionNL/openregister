## Tasks

- [x] 1. Write the OpenSpec change against `rapportage-bi-export` with the story's scenarios.
- [x] 2. `ReportVocabularyRows` reads a section's vocabulary (`true` for the `groupBy` property's declaration, or a scheme uri) through `VocabularyDeclarationResolverInterface` and `CodedOptionsBuilderInterface`, and puts every value in the section's groups with its label.
- [x] 3. `ReportTemplateGenerator` applies it to every section it resolves; the HTML and spreadsheet writers show a group's label before its key.
- [x] 4. Unit tests: 17 values with 5 counted give 17 labelled rows with 12 zeros, a scheme uri, a value outside the vocabulary, no vocabulary, an unreadable vocabulary, the HTML label.
- [x] 5. Documentation with an example (`docs/Features/report-vocabulary-rows.md`).
- [x] 6. Unnest array properties in grouping: already done by the aggregation runner (aggregation-api, "Grouping on an array property counts each element"; the native SQL path defers such a request to the PHP path), so the report only reads its groups.
- [x] 7. `ReportMultiValueGroups`: a grouped section over an array property gets a `note` in its data and at the end of its subtitle, which every writer shows.
- [x] 8. Unit tests for the array scenario: the note on an array property, none on a scalar one, only grouped sections with a group field judged.
