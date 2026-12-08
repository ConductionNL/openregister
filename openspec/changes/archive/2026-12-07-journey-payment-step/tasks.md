# Tasks: journey-payment-step

## 1. Journey vocabulary

- [x] 1.1 `payment` in `JourneyDefinition::STEP_TYPES`, with `PAYMENT_GATES` (`required`, `optional`) and `PAYMENT_AMOUNT_KEYS` (`amount`, `currency`, `fee`, `price`)
- [x] 1.2 `forms` register: `payment` in `journey.steps[].type`, the step's `provider`, `subject` and `gate` (default `required`) documented; descriptor, register and journey schema at 1.3.0

## 2. Save-time checks

- [x] 2.1 `JourneyAuthoringValidator` (through `JourneyPaymentStepCheck`) refuses a `payment` step without a provider, whose `subject` is not a write of a step before it (`as`, else `write<index>`), that carries an amount key, or whose gate is not `required`/`optional`; finding code `payment-step`, naming the step
- [x] 2.2 PHPUnit: `JourneyPaymentStepCheckTest` (each fault under the step, position naming, no earlier write) and `JourneyAuthoringValidatorTest` accepts a payment step after its subject's write (gate required, optional, absent; an unnamed write as `write0`) and refuses each of the four faults, a subject written by the payment step itself and a payment step before the write; the step-type test uses an unknown type other than `payment`

## 3. Archive

- [x] 3.1 Delta merged into `openspec/specs/form-and-journey-registry/spec.md`; change archived
