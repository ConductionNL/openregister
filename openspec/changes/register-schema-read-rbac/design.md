# Design

## Decision: which reads keep the check

A read keeps the check when it **returns the definition to the caller**. A read passes
`_rbac: false` when it **uses the definition to do something else**: serve, validate or
authorize an object, run a job, a listener or a repair, or import a configuration.

Why: the object plane has its own authorization (the schema's `authorization` block,
evaluated by `AuthorizationRuleEvaluator`). It has to load the schema to evaluate it.
If that load were refused by the register/schema rule, a user the schema admits would
be refused by a second, unrelated rule, and every anonymous public object read would
fail unless the organisation also granted `public` read on schemas. Reading a
definition in order to enforce it is a system read.

## Anonymous callers

`hasRbacPermission()` refuses an anonymous caller unless it is a trusted system caller
(CLI, `SystemOperationContext`) or the organisation grants `public` for the action.
Under the decision above, anonymous public object reads pass `_rbac: false` for their
schema lookups, so they keep working. An anonymous request for a definition itself
(`GET /api/schemas/{id}` without a session) is refused unless `public` is granted.

## Order of work

1. Flip every plumbing, request-path, system and import caller in `callers.md` to
   `_rbac: false` with a comment (no behaviour change yet: the flag is still ignored).
2. Turn the check on in both `find()` methods.
3. Unit tests: a user without the read permission is refused with 403 on default
   arguments; `_rbac: false` is not refused; the check runs before a cache hit.

Step 1 lands before step 2 so no caller is locked out between them. Each step stays
under the 1,000-line PR limit.

## Also in scope

`findMultiple()` and `findOrSkip()` pass the flag through `find()`, so they inherit the
check. `getSchemasOfRegister()` passes `rbac` to `RegisterLinkedSchemas`; it is listed
with the other callers.
