---
kind: code
---

# Proposal: calculation-pick-operator

## Why

A dossiq tender is a case whose procedure facts (procedure kind, estimated value, threshold, award criterion, CPV codes) are answered case properties: a list of `{name, value}` on the case. The coordinator decided on 3 Dec 2026 (DECISION 05:25Z, option (a), for dossiq `tenders-run-on-the-tender-case-type` 4.2 and REQ-PPP-004) that a material change after publication is configuration over the calculation engine: the confirmed contract notice stores the published values, and a materialised calculation per rule field compares the live value with it.

The calculation language cannot read one answered property out of such a list. `prop` walks dotted object keys (`@self`, `@ref`, `@aggregate`), not list items by the value of one of their keys. So no calculation can say "the value of the answered property named geraamdeWaarde" (helper-dossiq-3, 05:26Z).

## What changes

- One operator in `CalculationEvaluator`, in a `ListPicking` trait:
  `pick: {from, where, equals, take?}` returns the first item of the list `from` whose key `where` equals `equals` (the equality `eq` uses), or that item's `take` key. Null when `from` is null or nothing matches.
- `from` and `equals` are expressions; `where` and `take` are key names. A malformed operand, or a `from` that resolves to something other than a list, is refused with an `EvaluationException`.
- The operator is published through `OperatorCatalogue` and accepted by `CalculationAnnotationValidator` without change, because both read `CalculationEvaluator::OPERATORS`. The list `from` reads is derived as a dependency like any other `prop`.

## Out of scope

- The dossiq configuration (the contract notice's published values, the per-field calculation, the MaterialChangeRule register). That ships in its own dossiq PR.
