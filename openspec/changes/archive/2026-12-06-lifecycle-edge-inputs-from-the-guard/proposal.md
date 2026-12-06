# Lifecycle edges: the guard may say what a listed move asks for

## Why

In the `provider` mode an app answered the available actions itself, so it
could publish per object what a move asks for. dossiq published a case's
closing move with a required `resultTypeId` input whose options were the
results of that case's own case type, and the case page's stage strip opened a
result picker. In the `edges` mode the inputs come from the edge or from
`edges.defaults`, which are the same for every object: they cannot name the
results of one case type, nor say that only the closing edge requires one.
Measured 6 December 2026 (dossiq change
`case-status-on-the-openregister-edges-lifecycle`, Nextcloud 34 + PostgreSQL
16): closing a case from the stage strip has no picker and is refused
`result_type_required`; two e2e tests in `case-lifecycle-on-the-page.spec.ts`
are red on it.

## What changes

- New optional contract `OCA\OpenRegister\Lifecycle\LifecycleInputsInterface`
  with `inputsFor(array $object, string $action, string $userId): ?array`.
- In the `edges` mode, when an edge's `requires` guard also implements it,
  the available actions publish the inputs it answers for that edge (field,
  required, label, options) in place of the declared ones. `null` keeps the
  declared inputs.
- A published field must be one the edge declares (the move's allowlist does
  not change); an answered field it does not declare is dropped and logged.

## What does not change

Static, graph and provider lifecycles; the move's allowlist and required
checks; an edge whose guard does not implement the interface.
