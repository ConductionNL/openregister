# Lane new-unit-bounds (fleet)

Ruben van der Linde (owner of the ConductionNL GitHub organisation) decided on 14 Dec 2026: every NEW unit (method or function) written anywhere in the fleet meets the five-star unit bounds. Decide everything yourself; never ask.

The bounds for a new unit:
- at most 15 code lines,
- McCabe complexity at most 5,
- at most 2 parameters (constructors included).

Why: between 12 Nov and 11 Dec feature build lanes added 48% of their new unit lines above 15 lines, and the unit properties of openregister fell (`tools/sig/unit-quality-drop-2026-12-11.md` in openregister). The existing ratchets only stop totals from getting worse, so new code keeps arriving at the old bounds.

## What to do

1. `ConductionNL/.github` (base main), `hydra-gates/scripts/lib/check_sig_maintainability.py` ratchet mode (gate 122). Today a finding is NLOC > 60, McCabe > 10 or 5+ parameters. Change it so that:
   - a NEW unit (it did not exist at the base) is a finding above 15 lines, McCabe 5 or 2 parameters;
   - a CHANGED unit is a finding when the change pushes it over one of those bounds, or makes it worse while it is already over (more lines, higher McCabe, more parameters);
   - an untouched unit, or a changed unit that was already over and did not get worse, stays INHERITED.
   Make the three bounds configurable (env or flag), defaulting to 15 / 5 / 2. Keep the duplication part as it is. Update the gate's tests and the hydra skill text that describes gate 122, and check that `hydra/scripts/diff-check.sh` picks the new bounds up (it runs the gates `--scope-to-diff`), so every lane sees them while building.
2. `ConductionNL/openregister` (base main): make `tools/sig/unit_ratchet.py` and its lander wiring apply the same rule to new and changed units, with tests. Sync openregister's vendored copy of the gate if the PR above changes shared code.
3. Constructors are the hard case (new services inject 3 to 11 dependencies). Do not add a "dependencies bundle" object that only hides parameters. Write a short guidance section in the gate's skill text: split a service by responsibility so each part needs at most 2 collaborators, use a value object for parameters that belong together, keep extracted helpers to at most 2 parameters with shared state on a context object. Then measure on openregister main how many units the new rule would flag if every current unit were new, and put that number in the PR body.

## Rules

- Branch `cloud/new-unit-bounds` in each repo; Conventional Commits, trailer `Assisted-by: ClaudeCode:claude-opus-5-5`, never Co-Authored-By or Signed-off-by, `[skip ci]` per WORKER.md. Each PR body ends with a `MERGE PLEASE` line.
- Never write the scanner vendor's or its platform's name in new branch names, commits, PR titles or bodies; say "the external maintainability scan". Existing identifiers stay as they are.
- Run only the touched tests and the diff check; no full suite, no Playwright.
- When both PRs are open: append `- <utc> new-unit-bounds: PRs <n>, <n>; current units that the rule would flag: <n> [skip ci]` to COORDINATOR-QUEUE.md on sig-pipeline/state, then create `accounts/done/new-unit-bounds`.
