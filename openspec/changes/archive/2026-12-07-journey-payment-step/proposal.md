---
kind: code
---

# Proposal: journey-payment-step

## Summary

A journey may declare a `payment` step (ADR-085 Decision 8, hydra#823): it
names the app that owns the money in `provider`, the object an earlier step
wrote in `subject`, and an optional `gate` (`required` or `optional`). It
carries no amount: the amount is the provider's published fee schedule.

## Motivation

shillinq `leges-at-intake` 2.2 raises leges on an application while the
applicant is still in the journey. nextcloud-vue's `CnJourney` renders a
`payment` step (nextcloud-vue#3211, #3219) and its run store speaks this
app's run API (nextcloud-vue#3230), and portaliq is mounting the journey. But
OpenRegister refuses to save such a journey: `JourneyAuthoringValidator` (run
by `JourneyValidationListener` on every save) accepts only `form`, `review`
and `confirmation`, and the `forms` register's `journey.steps[].type` enum
says the same. So no journey with a fee can exist on an instance.

## What changes

- `JourneyDefinition::STEP_TYPES` gains `payment`; `PAYMENT_GATES` and
  `PAYMENT_AMOUNT_KEYS` name the step's own vocabulary.
- `JourneyAuthoringValidator` judges a `payment` step at save with the same
  four rules the renderer applies (`journeyShapeErrors` in nextcloud-vue), so
  an author learns about a bad step when saving, not when a resident opens
  it: a provider is named; the subject is the `as` (else `write<index>`) of a
  write a step BEFORE it makes; no `amount`, `currency`, `fee` or `price`; a
  gate, when given, is `required` or `optional`. Code `payment-step`.
- `lib/Settings/forms_register.json`: `payment` in the step type enum and the
  step's `provider`, `subject` and `gate` properties; descriptor 1.3.0 so an
  upgraded instance takes the new shape.

## Out of scope

- Enforcing the gate on the server. The provider keeps the outcome against
  the subject (shillinq's payment request on the object); the run records no
  field for it, as ADR-085 Decision 8 says. A run resumed past a `required`
  payment step is still held by the renderer, which asks the provider again.
- The provider's endpoint and renderer (shillinq) and the host page
  (portaliq).
