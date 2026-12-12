# ADR-014: SIG components are the top-level directories (amended: the functional areas)

**Status**: accepted (2026-11-09), amended 2026-12-11. The amendment below replaces the decision: the
components are the ten functional areas of ADR-012, with the frontend as its own component. The original
text stays for the record.

**Date**: 2026-11-09, amended 2026-12-11

## Context

SIG rates component independence and component entanglement per component. What counts as a component is
therefore a scoping choice, and it moves both ratings.

SIG's guidance for producers defines it. "Evaluation Criteria Trusted Product Maintainability: Guidance for
Producers" (SIG and TÜV NORD CERT), section 2.2, says: "Top-level components are the first subdivision of a
software system as seen by the developers, and are therefore visible in the source code, typically through
the directory structure or through naming conventions." It adds: "only top-level components are considered
during the maintainability evaluation." Section 2.1 says the system owner defines the system boundary during
scoping.

Until now `sigrid.yaml` read `component_base_dirs: ["lib", ""]`. That made every directory under `lib/` a
component. Those directories are technical layers (`Controller`, `Service`, `Db`, `Event` and so on), so
every call from a controller to a service was a call between components. ADR-012 proposed functional
components defined by file pattern instead.

Measured on main with the gate-122 estimate tool:

| component definition | exposed code | independence | entanglement |
|---|---|---|---|
| every directory under `lib/` | 10.3% | 2.63 | 3.91 (degree 0.0598) |
| functional components by pattern (ADR-012) | 35.7% | about 1 | about 2 (degree 0.1963) |
| top-level directories | 0% (100% hidden) | 5.5 | 5.5 (0 lines, 0 violations) |

With top-level directories the overall maintainability estimate is 4.65 to 4.73.

## Decision

A SIG component is a top-level directory of the repository, as developers see it:

- `lib/` is the backend (PHP).
- `src/` is the frontend (Vue).
- `appinfo/`, `templates/` and every other top-level directory with production code is a component of its own.

`sigrid.yaml` declares this with `component_base_dirs: [""]`. Every subdirectory of the repository root
becomes a component. Files in the root itself are grouped into one component, "Root files", as automatic
detection does. A new top-level directory becomes a component without a change to `sigrid.yaml`.

`component_depth: 1` was the other candidate. Sigrid's scope reference does not say how it treats files in
the root. The "Root files" behaviour is documented with `component_base_dirs`, so we use that option.

## Consequences

- The component view matches what a developer sees on opening the repository.
- The layering inside `lib/` stays an internal architecture rule. ADR-013 still governs it: controller to
  service to mapper, no calls back from a lower layer, events instead of calls upward. Our own architecture tests in `tests/Unit/Architecture/` enforce it, with
  the dependency test of ADR-013 Rule 5.
- ADR-012's functional component block is not adopted as the SIG definition. ADR-012 is superseded in part by
  this ADR, for the SIG component definition. Its guidance on published contracts in `lib/Kernel` may stay as
  internal guidance.
- `sigrid.components.yaml` is no longer a candidate for `sigrid.yaml`.
- The two SIG ratings no longer tell us about coupling inside the backend. Our own architecture test does.

## Alternatives considered

- **Functional components by file pattern (ADR-012).** Measured 35.7% exposed today. It needs about 780
  interface moves before it rates well, and 335 patterns to maintain. Rejected.
- **Every directory under `lib/` as a component.** Measured 10.3% exposed, with a floor near 4.4% however many
  interfaces are added. Those are technical layers, not the first subdivision as developers see it. Rejected.

## Source

SIG and TÜV NORD CERT, "Evaluation Criteria Trusted Product Maintainability: Guidance for Producers",
sections 2.1 and 2.2. Sigrid scope reference:
https://docs.sigrid-says.com/reference/analysis-scope-configuration.html. Measurements with the gate-122
estimate tool on main.

## Related

- ADR-012: functional components over the Nextcloud layout (superseded in part).
- ADR-013: component dependency rules, now the internal rules of the backend.
- `ARCHITECTURE.md`: the component section for assessors.

## Amendment 2026-12-11: the components are the functional areas

Decided by Ruben on 2026-12-11.

### Why

A folder is not a component in a Nextcloud app. Nextcloud places a class by its kind: every controller in
`lib/Controller/`, every entity and mapper in `lib/Db/`, every job and command where `info.xml` expects it.
The directories under `lib/` are technical layers, and a top-level directory such as `lib/` holds the whole
backend. Neither is the first subdivision as the team sees it.

The first external scan grouped by the sub-directories of `lib/` and `src/` (15 components, entanglement 1.4).
Its presentation of the results says that how the code is organised is the team's choice (slide 50), and it
put the frontend in a Remainder because our functional definition covered `lib/` only (slide 49). In that
definition 10 of 11 components were in cycles. Since then the areas have been made to depend in one direction
(openspec change `functional-areas-depend-in-one-direction`): today there are no cycles between them.

### Decision

- The components are the ten functional areas of ADR-012 (Kernel, Core, Processes, Configuration, Compliance,
  Integrations, Files, Search, Notifications, Platform), defined by file pattern over the unchanged Nextcloud
  layout, plus:
  - `appinfo/*.php` and `templates/` in Platform, next to `lib/AppInfo`, `lib/Settings` and `lib/Sections`:
    the route table and the page shells Nextcloud loads for the app;
  - **Frontend**: `src/`, the three hand-written scripts in `js/` and `css/`, as one component;
  - **CodeRunner**: the flow code runner ExApp in `exapps/`, a separately deployed Node service.
- `sigrid.yaml` declares them in a `components:` block, the option the scope reference calls "Manually define
  components by listing file and directory patterns". `component_base_dirs` is removed: the reference
  presents the directory options and the pattern list as alternatives.
- `scripts/component-patterns.py` generates the block from `scripts/component-map.csv` and writes it into
  `sigrid.yaml` between GENERATED markers; the rest of the file stays hand-maintained. It writes the same
  block to `sigrid.components.yaml`, which the backend tools (the modularity ratchet, deptrac, the dependency
  analysis) read.
- `tests/Unit/Architecture/ComponentDefinitionTest.php` fails when a measured file matches no component
  (a Remainder) or more than one, when a component holds both PHP and frontend code, when the block and the
  csv disagree, when the copy differs from `sigrid.yaml`, and when `sigrid.yaml` defines components by
  directory again.

### The frontend as one component

The frontend has no code dependency on the PHP backend: it talks to it over HTTP. `tools/sig/frontend_components.py`
measured two definitions on 637 frontend files (1,312 import edges):

| Frontend definition | Hidden code | Lines between components | Violation degree | Cycles | Independence | Entanglement |
|---|---|---|---|---|---|---|
| One component | 100% | 0 | 0 | none | 5.5 | 5.5 |
| Split over the ten areas by feature words in the path | 43.1% | 36 | 0.216 | 13 pairs | 1.05 | 2.06 |

The frontend is organised by kind (views, modals, store, services), like the backend before ADR-012, so a split
by area exposes most of its code. One component it is. A later split follows the same route as the backend:
a map per file and contracts first.

### Consequences

- The scan measures the definition the team works with, and the ratchet that keeps the areas acyclic
  (`tools/sig/modularity_check.py`) now protects the rated number directly.
- The pattern block is long (about 3,700 lines), because the Nextcloud layout mixes areas inside one directory.
  It is generated, so the cost is the csv row a new file needs, which the test asks for by name.
- The estimate now measures real coupling between the areas. With the gate-122 estimate tool on main of
  2026-12-11 (`dea6242ea18`), backend only:

  | Component definition | Hidden code | Independence | Violation degree | Entanglement | Overall |
  |---|---|---|---|---|---|
  | Top-level directories (`lib/` as one) | 100% | 5.5 | 0 | 5.5 | 5.02 to 5.03 |
  | Every directory under `lib/` (what the scan did) | 82.8% | 1.93 | 0.0556 | 4.02 | 4.23 to 4.34 |
  | The ten functional areas (this amendment) | 91.8% | 3.01 | 0.0037, no cycles | 5.40 | 4.57 to 4.61 |

  Independence stays below 4 stars (94.5% hidden needed): 8.2% of the backend (45,193 lines) is referenced from
  another area, 25,131 lines of it in Core and 11,291 in Kernel, and 32,598 lines are concrete classes rather
  than interfaces. Reducing that is the work of the ADR-119 stages, not of this definition.

Source for the amendment: https://docs.sigrid-says.com/reference/analysis-scope-configuration.html, section
"Defining components"; the presentation of the first scan's results, slides 49 and 50.
