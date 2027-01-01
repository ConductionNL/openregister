# A lifecycle transition fires when a date field passes

## Why

Apps need an object to change state on its own when a date passes: a conference round
moves from `booking-open` to `booking-closed` at `bookingClosesAt` (learniq#3849). Today
the only options are an app-specific background job or a `scheduled` notification that can
only notify. Ruben decided on 28 Dec 2026 (learniq#3849) that this is a flow step: a
scheduled OpenRegister transition, with no app-specific job.

Two parts of OpenRegister already do most of this:

- `x-openregister-lifecycle.transitions` with `autoWhen` fires a transition after a write
  (object-lifecycle, "A lifecycle transition MAY fire automatically when its `autoWhen` rule
  holds after a write"). It never fires without a write, so it cannot react to time passing.
- The business-timer sweep (`FlowTimerService`, flow-business-timers) fires a durable,
  subject-bound `expiry` timer exactly once, across restarts, and already knows the outcome
  `transition:<action>`. It applies outcomes to tasks only, and only a `wettelijk` timer may
  enforce.

## What changes

- A transition MAY declare `firesAt: "<date property>"`. OpenRegister arms an `expiry`
  business timer for the object when it is saved in one of the transition's `from` states with
  that property set, re-arms it (supersession) when the date changes, and cancels it when the
  object leaves the `from` states or the property is cleared.
- The timer's outcome is `transition:<name>`. When the sweep fires it, the transition runs
  through `TransitionEngine` on the system path (REQ-TAS-001/002), so the transition's guards,
  `actions[]` and notifications run and the audit trail names the system as actor.
- A timer armed from a schema's lifecycle declaration (`origin: lifecycle`) may carry an
  enforcing outcome with legal effect `none`. This narrows the "only a legal one enforces"
  rule, which guards against a staff member turning a service norm into a hard stop: here
  the schema author declared the move, so no person chooses to enforce.
- No new background job: the existing timer sweep fires it.

## Out of scope

- Offsets from the date (`firesAt` plus a duration) and business-time calendars for it.
- A UI for declaring `firesAt`; it is register JSON.

## Impact

- `x-openregister-lifecycle` gains one optional key; schemas without it behave as before.
- `FlowTimerFactory` accepts the lifecycle origin; `FlowTimerService::applyOutcome()` applies
  `transition:` outcomes to `object` subjects.

Tracking: ConductionNL/openregister#20745
