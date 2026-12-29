# Tasks

- [x] 1.1 Spec delta: extended-field-types names the vocabulary's types instead of `PropertyValidatorHandler::TYPES`
- [x] 2.1 Export the five tables to `lib/Service/Schemas/property-vocabulary.json` and read them through `PropertyVocabularyTables`
- [x] 2.2 Callers (`PropertyValidatorHandler`, `PropertyVocabulary`, `OpenRegisterMapper`, tests) read the tables there
- [x] 2.3 `PropertyVocabularyTablesTest`: table shapes, the constant-keyed modifiers, the flat key list
- [x] 3.1 Spec delta: computed-fields names `CalculationEvaluator::operators()` instead of the removed constant
- [x] 3.2 Export `CalculationEvaluator::OPERATORS` to `lib/Service/Calculation/calculation-operators.json`, read by `CalculationEvaluator::operators()`; callers and tests read it there
- [x] 3.3 `CalculationOperatorsFileTest`: every operator described, every alias in the catalogue
