# Proposal: an import moves a state together with the fields that pick its lifecycle

## Why
A flow that imports cases (`object-write` with `lifecycle: import`) writes the case type and the
state the source system has. When the stored case had another case type, the state was refused:
`lifecycle-off-edge-refused: "<state>" is not a state this lifecycle knows`. The off-edge move judged
the new state by the lifecycle of the case as stored, so by the old case type's workflow template,
which does not know the new type's states.

Reproduced on a scratch Nextcloud with dossiq's `conduction-issues` package:
- an import create of a case with the Issue case type and its first status succeeds;
- an import update that moves a case to another state of the same type succeeds;
- an import that writes a case of another case type, in that type's first status, is refused.

## What changes
- `LifecycleOffEdgeMoveInterface::moveOffTheEdgesWith(objectId, move)`: `toState`, `app`, `reason`
  and `with`, the fields that change with the state. The state is judged by the lifecycle of the
  object with `with` laid over its stored fields, and the move saves those fields with the state, so
  the case is never saved with the new state under the old type. `moveOffTheEdges()` is this method
  without `with`, so it is unchanged.
- An import write passes, as `with`, the payload's fields that pick the lifecycle's edges: the
  properties `edges.match` reads (`caseType`, `variant`) and the `edges.pin` property.

## Impact
Generic. A lifecycle without edges, or a payload that does not change those fields, moves exactly as
before.
