## Tasks

- [x] 1. Write the OpenSpec change against `rapportage-bi-export` with the story's scenarios.
- [x] 2. `ReportVocabularyRows` reads a section's vocabulary (`true` for the `groupBy` property's declaration, or a scheme uri) through `VocabularyDeclarationResolverInterface` and `CodedOptionsBuilderInterface`, and puts every value in the section's groups with its label.
- [x] 3. `ReportTemplateGenerator` applies it to every section it resolves; the HTML and spreadsheet writers show a group's label before its key.
- [x] 4. Unit tests: 17 values with 5 counted give 17 labelled rows with 12 zeros, a scheme uri, a value outside the vocabulary, no vocabulary, an unreadable vocabulary, the HTML label.
- [x] 5. Documentation with an example (`docs/Features/report-vocabulary-rows.md`).
- [ ] 6. Unnest array properties in grouping, in the runner's PHP path and its native SQL.
- [ ] 7. A grouped section over an array property states that totals may exceed the number of objects.
- [ ] 8. Unit tests for the array scenario.
