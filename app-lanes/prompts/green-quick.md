# Lane green-quick-<repo> (Ruben, 17 Dec 2026): last steps to a green main

Read accounts/WORKER.md first (one PR per repo, non-draft when ready, feature/ branch; nextcloud-vue targets development).
## REPO=nextcloud-vue
Only 'Security (npm)' is red on development (run 49934563076): npm audit flags a vulnerable `minimatch` reached through a dependency. Fix with the smallest change: update the parent dependency, or an `overrides` entry pinning a fixed minimatch, then `npm ci && npm audit --audit-level=<the workflow's level>` must exit 0 and the build and unit tests must pass.
## REPO=launchpad
Red on main (run 49949202832): Security (composer) and Hydra gate 4: guzzlehttp/guzzle 7.19.1 has advisory PKSA-m2sm-vwsc-j9wy (high): update guzzle (and what requires it) to the fixed release, composer audit must exit 0. Hydra gate 16: 61 changed methods without @spec: add the right `@spec openspec/...` tags (or a reasoned `@spec exclude`). Gates 22 and 53: one schema violation in src/manifest.json and one in the assembled manifest: fix per the gate's report. Gates 122/123 and the maintainability floor: re-check after .github#1091 (merged 17 Dec 06:00Z); only if still red, name the units and leave them for refactor lanes.
Touch accounts/done/$LANE when the PR is open.
