# Pages that the shared widgets already express are manifest config

## Why

Several of OpenRegister's routed pages are `type: "custom"` components although the shared page
types in `@conduction/nextcloud-vue` already draw them: a roadmap, a reports list, a settings
section and three read-only lists. Each custom page brings its own header, actions and empty
states, so it looks and behaves differently from every other page in the fleet, and each one
is code to keep in step with the library. Ruben decided on 29 Dec 2026 that every page in every
Conduction app becomes manifest config over the shared widgets (story
ConductionNL/openregister#21664).

## What changes

- `features-roadmap` (`/features-roadmap`) becomes a `roadmap` page. The shared
  `CnFeaturesAndRoadmapPage` reads the same `features_roadmap_*` initial state the old wrapper
  read, so the route, the menu entry and the admin opt-out stay as they are.
  `FeaturesRoadmapIndex.vue` is deleted.
- `myAccount` becomes a "Scoped app passwords" section of the user settings dialog, and
  `/mijn-account` redirects to the dialog (`#user-settings`).
- `mergeOperations` becomes an `index` page over the `merge-operation` register with a
  Reverse row action.
- The components those pages no longer use are deleted, and the registry no longer lists them.
- `reports`, `duplicates` and `queueHealth` need a capability the shared widgets lack; each
  moves to its own gap story (ConductionNL/openregister#21762, #21763, #21764), which carries
  its own spec delta.

No route, endpoint or permission changes: every function a converted page offered stays
reachable on the same route with the same rights check.

## Impact

- `src/manifest.json`, `src/registry.js` and the views of the converted pages.
- No backend change.
