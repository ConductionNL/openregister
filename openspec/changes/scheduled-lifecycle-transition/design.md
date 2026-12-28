# Design

## D-1 Declaration

```json
"x-openregister-lifecycle": {
  "field": "status",
  "transitions": {
    "close-booking": { "from": ["booking-open"], "to": "booking-closed", "firesAt": "bookingClosesAt" }
  }
}
```

`firesAt` names a property of the schema whose format is `date` or `date-time`. A `date`
value fires at 00:00 of the next day in the instance time zone (the date has passed when
the whole day has). Schema save refuses an unknown property, a property of another format,
`firesAt` together with `autoWhen` on one transition, and `firesAt` in graph or provider
mode (the same modes `autoWhen` refuses).

## D-2 Arming is a projection of the object

After every object save (the same hook the `autoWhen` pass uses), a reconciler compares the
object with the armed lifecycle timers bound to it (subject type `object`, subject uuid, and
metadata `transition`):

| Object state | Armed timer | Action |
| --- | --- | --- |
| in a `from` state, date set | none | arm |
| in a `from` state, date set | other moment | supersede (re-arm), as "A deadline's anchor is stored" |
| in a `from` state, date set | same moment | nothing |
| left the `from` states, or date cleared | armed | cancel with reason |

A date already in the past arms a timer that the next sweep fires; it does not fire inside
the save, so a save never moves the object twice in one request.

## D-3 Firing

`FlowTimerService::applyOutcome()` today returns early for any subject type other than
`task`. For subject type `object` and an outcome `transition:<name>` it calls
`TransitionEngine` on the system path with `SystemApproval`, so the transition's guards,
`actions[]` and notifications run (REQ-TAS-002). A refused guard is recorded on the timer's
ledger as the outcome and the object stays where it is; it is not retried.

Before it moves the object, the firing re-reads the object: if it is no longer in a `from`
state, or the date moved into the future, the timer is cancelled instead (a save that raced
the sweep wins).

## D-4 The legal-effect rule

"Only a `wettelijk` timer may enforce" exists so that a person arming a timer cannot turn a
service norm into a hard stop. A lifecycle timer is armed by OpenRegister from the schema,
never by a person, so the factory accepts an enforcing outcome with legal effect `none` when
the timer's origin is `lifecycle`. The origin is set by the reconciler only; an `arm()` call
from the API or a flow cannot set it.

Rejected alternative: arm it as `wettelijk`. That would record a booking window closing as a
statutory breach that outlives completion, which is false.
