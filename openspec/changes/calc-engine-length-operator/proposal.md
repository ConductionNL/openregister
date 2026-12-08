# Proposal: calc-engine-length-operator

## Why

An app that scores its objects with a materialised calculation needs to count how much text a property holds. Pipelinq's lead score (board PqAdmin, Leadbeheer > Scorecriteria; pipelinq change `score-criteria-admin`) has the criterion "description longer than 100 characters", which an admin can switch on. The `CalculationEvaluator` has no operator that measures a text or a list, so pipelinq refuses that criterion (409) until OpenRegister offers one.

## What changes

- One new operator `length` in the `string` category, arity 1, result integer: the characters of a text (multibyte-safe), the items of a list, the characters of a number's or boolean's text form, and 0 for a missing or null operand (so `{"gt": [{"length": [{"prop": "description"}]}, 100]}` reads a missing description as empty).
- It is in `CalculationEvaluator::OPERATORS`, so the annotation validator accepts it and the operator catalogue lists it. Additive: no existing operator changes.

## Out of scope

Byte length, word counts and trimming. Cross-object counting stays with `x-openregister-aggregations`.
