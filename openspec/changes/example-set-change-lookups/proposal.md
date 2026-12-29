# A change can look up an object in another app

## Why

An example set can link two apps' data only through a lookup, because `{{object:}}` does not cross fragments. Objects can carry `lookups`; changes cannot. So a set that wants to link its object to another app's object has to put the lookup on the object itself. If that app is not installed, the lookup finds nothing and the whole set refuses to install. Marking the object optional does not help when other objects point at it.

shillinq#4334 hit this. Its reviewer found that linking the Noorderwaard customer to its pipelinq client makes the conduction set refuse to install without pipelinq.

## What changes

A change MAY declare `lookups`, in the same shape as an object's. They are resolved before the change's `where`, `set` and `append` are filled, so those may quote `{{lookup:<name>}}`. A change marked `optional: true` whose lookup finds no row is left out with a note. Any other failed lookup refuses the change, as for an object.

## Impact

- `ExampleSetInstaller`: the check, the install and the follow of a recorded change resolve the change's lookups first.
- Spec: REQ-EXS-011 gains the sentence and three scenarios.
- Tracking story: ConductionNL/openregister#17476.
