## 1. Evaluator operator

- [x] 1.1 Add `length` to `CalculationEvaluator::OPERATORS` (string, arity 1, integer) and its arm in `evaluateValueOperator()` with `lengthOf()` (text: `mb_strlen`; list: `count`; number/boolean: text form; null: 0). (verified: lib/Service/Calculation/CalculationEvaluator.php, tests/Unit/Service/Calculation/CalculationEvaluatorTest.php)

## 2. Tests

- [x] 2.1 Evaluator cases: multibyte text, missing operand inside `gt`, list, number, boolean. (verified: tests/Unit/Service/Calculation/CalculationEvaluatorTest.php)
- [x] 2.2 The annotation validator accepts a calculation that uses `length`. (verified: tests/Unit/Service/Calculation/CalculationAnnotationValidatorTest.php)
