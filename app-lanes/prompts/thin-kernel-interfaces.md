# Lane thin-kernel-interfaces (openregister)

Ruben van der Linde (owner of the ConductionNL GitHub organisation) wants every maintainability property of openregister at 5.0 or higher in the external scan. Decide everything yourself; never ask.

## Why

The external maintainability scan counts an interface file's code as one unit: `ObjectServiceInterface.php` (115 lines) and `ObjectOperationsInterface.php` (69) were among its longest units on 12 Nov. On main `2aedb5954ed`, 122 of the 1338 `*Interface.php` files under `lib/` have more than 15 code lines (comments and blank lines excluded). Wide interfaces also keep module coupling high, because every caller depends on the whole contract.

## What to do

Repo ConductionNL/openregister, base `main`, own clone.

1. List the interface files under `lib/` with more than 15 code lines, largest first, with for each method the callers that use it (grep or phpstan).
2. **Never change `lib/Contract/**`, `lib/Api/**` or any interface another fleet app implements or type-hints** (WORKER.md PUBLISHED CONTRACTS; gate 67 keeps `lib/Contract` equal to hydra-gates/contracts). Grep the fleet (`fleet_checkout.sh` / `fleet_surface.py` in `tools/sig/`) before touching an interface. For a published wide interface, leave it in place and only retype openregister's own callers to the new thin interfaces where that is safe.
3. Split each internal wide interface (`lib/Kernel/Contracts/**` and other internal ones) into thin role interfaces of at most 15 code lines, grouped by what callers use together. The old interface extends the thin ones so implementations and the container keep working; retype callers to the thinnest interface that covers their use. Thin interfaces go under `lib/Kernel/Contracts/<Area>/` mapped to Kernel (see ComponentDefinitionTest and the Core->Search cycle fix #15899: a contract under `Kernel/Contracts/<Area>` must map to Kernel).
4. One PR per interface family. Run `tools/sig/modularity_check.py --check` on each: it must not report new references against the order or new exposed files.

## Rules

- Branches `cloud/thin-iface-<name>`; Conventional Commits, trailer `Assisted-by: ClaudeCode:claude-opus-5-5`, never Co-Authored-By or Signed-off-by, `[skip ci]` per WORKER.md. Each PR body ends with a `MERGE PLEASE` line and states code lines of the interface before and after. Never write the scanner vendor's or its platform's name in branch names, commits, PR titles or bodies.
- New units meet the five-star bounds (WORKER.md, 14 Dec).
- Per PR: diff check, ComponentDefinitionTest, ComponentDependencyRulesTest, the unit tests of the touched classes; no full suite, no Playwright.
- Work largest first and keep going; after each 10 merged interfaces append `- <utc> thin-kernel-interfaces: <n> wide interfaces left [skip ci]` to COORDINATOR-QUEUE.md on sig-pipeline/state. When none above 15 lines are left outside the published contracts, create `accounts/done/thin-kernel-interfaces`.
