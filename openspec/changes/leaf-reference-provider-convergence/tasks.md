# Tasks: leaf-reference-provider-convergence

## Decision (this change — no code)

- [x] Human review of the decision: coexist with a documented boundary; reject
      convergence; do not build a bridge now.
      > 5 Dec 2026 08:09Z, coordinator DECISION (Ruben away, delegated) in COORDINATOR-QUEUE.md: accepted as decided, coexist with a documented boundary, no IReferenceProvider bridge now. ADR-066 decision #6 already reads "RESOLVED: coexist" on hydra main.
- [x] Confirm the capability comparison table in `design.md` matches the merged
      leaf contracts (`LeafDescriptor`, `IntegrationProvider` `app-local`,
      `RegisterLeafProvidersEvent`) and the current `IReferenceProvider` surface.
- [x] Confirm the author-facing boundary rule reads cleanly for leaf authors.
      > 5 Dec 2026 (or-03): read in `docs/Integrations/leaf-system.md` "Leaf or `IReferenceProvider`?": a two-row table by what is being built, two "never" rules, and the one overlap resolved by context with no adapter. Reads cleanly.

## Follow-up (tracked, not landed by this change)

Not tasks of this change, so plain bullets: the ADR amendment is a hydra governance change (queued for a human), the bridge waits on a driver.

- Amend ADR-066 decision #6 from *deferred* to *decided: coexist* with the
      status note drafted in `design.md`: done, hydra main carries it (checked 5 Dec 2026, or-03).
- [x] Add the boundary rule to the leaf-authoring docs
      (`openregister/docs/Integrations/leaf-system.md`) so authors see it at the
      point of choice.
- If and only if a concrete driver appears (an app with an existing
      `IReferenceProvider` wanting a single-entity OR widget for free), open a
      separate change to spec the bridge adapter, scoped strictly to single-entity
      read-only render. Not in scope here.

## Validation

- [x] `openspec validate leaf-reference-provider-convergence --strict` passes.
