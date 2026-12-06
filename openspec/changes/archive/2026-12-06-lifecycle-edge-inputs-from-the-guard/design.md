# Design: lifecycle-edge-inputs-from-the-guard

## D-1 One tag, two questions

`LifecycleEdgeVerdicts` (openregister#13355) already resolves each listed
edge's `requires` guard to ask whether the reader may take it. The same
instance is asked what the move asks for when it implements
`LifecycleInputsInterface`. No second annotation key: the app that guards the
edge is the app that knows its inputs, and the resolution, memo and failure
handling are the guard's.

## D-2 The answer replaces, the declaration bounds

The answer replaces the published `inputs` of that edge for that object. Each
answered entry is normalised like a declared one (`field`, `required`, `label`,
`options` as `[{value, label}]`). A field the edge does not declare is dropped
and logged: the list never offers what the move would refuse.

## D-3 Required on the save path

`required: true` in an answer is a presentation; the move's own required check
reads the declaration. An app that needs the field on one edge only refuses its
absence in its guard (dossiq already does: `result_type_required`).

## D-4 Failure

A guard that throws while answering leaves the declared inputs (with `offer:
false` respected) and is logged, as the verdict does.
