# A lifecycle reads its edges from a definition object

## Why

An app whose state machine is authored as data (dossiq: a case type's published
`workflowTemplate` lists `transitions[]` from status to status, each with guards,
the roles allowed to make it and the actions it fires) has two ways onto
OpenRegister's lifecycle today, and neither lets OpenRegister own the move:

- **`graph` mode** derives moves from ordered sibling objects (`forward`,
  `adjacent`, `any`). It has no edge list: it cannot say "from Ontvangen you may go
  to In behandeling or to Buiten behandeling, but not to Afgehandeld", and it
  refuses per-edge conditions and guards because the save path does not see them.
- **`provider` mode** hands the whole move to an app service. dossiq's
  `StatusTransitionService` (797 lines) is that provider. It works, but it is an
  app-owned engine, and it is the last path on dossiq's ADR-005 sunset list
  (`gate-23-exceptions-retired` task 4.1: "dossiq retires `StatusTransitionService`
  when it lands").

What is missing is a third declarative mode: **read the edge list from a related
definition object**, and turn every edge into the same transition OpenRegister
already enforces for a static `transitions` map (authorization gate, `requires`
guard, `actions[]`, the save-path listeners, the audit record). The app keeps
authoring the definition; OpenRegister runs it.

## What changes

- `x-openregister-lifecycle` accepts an `edges` block naming the definition schema,
  how the object finds its one definition (`match`, plus constant `where` filters),
  the property that holds the edge list, and the key names inside an edge.
- One resolver turns the definition's edges into the normalised transition shape
  (`from`, `to`, `label`, `authorization`, `requires`, `actions`) keyed by the
  edge's id. Everything downstream reads that shape and does not know the edges
  came from data: `availableActions()`, `transition()`, `LifecycleValidationListener`
  and `LifecycleActionListener` on the ordinary save path.
- Fail closed: no matching definition, more than one, or an unreadable edge list
  means no move is offered and a direct write of the lifecycle field is refused.
- Schema validation accepts the block and refuses it next to `transitions`,
  `graph` or `provider` on the same field.

## What does not change

- The static `transitions` map, `graph` mode and `provider` mode behave exactly as
  before. Nothing migrates on its own; an app opts in by declaring `edges`.
- dossiq's `workflowTemplate` keeps its current shape (`transitions` as a
  JSON-encoded string). The resolver accepts an array or a JSON-encoded array.

## Impact

- OpenRegister: `LifecycleAnnotationValidator` (new block, mode exclusivity), a new
  `LifecycleEdgeResolver`, `LifecycleTransitionResolver` (reads resolved edges as
  transitions), `TransitionEngine` (available actions and the move), the two
  save-path listeners.
- dossiq: once this ships, a follow-up change declares `edges` on `case.status`
  over `workflowTemplate` and retires `StatusTransitionService` (its guards become
  registered `LifecycleGuardRegistry` tags, its automatic actions registered
  lifecycle actions). That change is dossiq's, not this one.
