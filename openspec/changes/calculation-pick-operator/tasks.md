# Tasks: calculation-pick-operator

<!-- HYDRA CAP: max 20 unindented `- [ ]` lines. This file uses 3. -->

- [x] 1.1 `pick: {from, where, equals, take?}` is dispatched by `CalculationEvaluator` (trait `ListPicking`) and listed in `OPERATORS` (REQ-PICK-01)
  - Test: `tests/Unit/Service/Calculation/PickOperatorTest.php`
- [x] 1.2 A malformed operand and a `from` that is not a list are refused, not read as null (REQ-PICK-02)
  - Test: `PickOperatorTest::testAMalformedOperandIsRefused`, `testAFromThatIsNotAListIsRefused`
- [x] 1.3 The validator accepts a `pick` and the list it reads is a derived dependency (REQ-PICK-01)
  - Test: `PickOperatorTest::testTheValidatorAcceptsAPick`, `testTheEvaluatorDerivesTheListAsADependency`
