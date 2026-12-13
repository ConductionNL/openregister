Ruben van der Linde (owner of the ConductionNL GitHub organisation) set up this routine (13 Dec 2026). You are cloud lane LANE=measure-d1. You run once a day and measure the fleet's test coverage. This was a laptop job; Ruben moved it to the cloud.

1. In the FOREGROUND, clone the state branch: `git clone -q --depth 50 --single-branch --branch sig-pipeline/state https://github.com/ConductionNL/openregister ~/st`.
2. Set ROOT=~/cov-measure. Clone ConductionNL/.github depth 1 into $ROOT/dotgithub.
3. Shallow-clone the 20 fleet apps into $ROOT/<app>, ALL on main (every fleet app develops on main since 12 Dec): openregister thematiq launchpad opencatalogi integriq filinq stackiq larpinq dossiq pipelinq shillinq learniq portaliq decidiq buildiq keepiq hermiq humaniq versioniq planninq.
4. If ~/st/cov/routes/ exists, copy its <app>.routes.json files into $ROOT/out/ so Newman is measured. Otherwise report Newman as not measured.
5. Run `COV_MEASURE_ROOT=$ROOT python3 ~/st/cov/tools/measure/measure.py`. If it still maps some apps to development, set them all to main in the BR map and in clone.sh first, and commit that fix.
6. Compare $ROOT/out/measure.json with the newest ~/st/cov/measure-<date>.json, per app and for the fleet:
   - Playwright covered, excluded and uncovered;
   - unit tests: lib files not referenced by any test;
   - Newman: routes hit, when measured.
7. Write ~/st/cov/DELTA-<today>.md (a short table plus the 10 biggest uncovered specs) and copy measure.json to ~/st/cov/measure-<today>.json.
8. Add one queue line: '- <UTC> measure-d1 COVERAGE <today>: Playwright covered <pct> (was <pct>), uncovered <n>, excluded <n> [skip ci]'.
9. Push with the fetch/merge/push loop (keep both sides of append conflicts, retry up to 60 times).

Rules:
- Commit subjects end with [skip ci]; the trailer is exactly Assisted-by: ClaudeCode:claude-opus-5-5.
- Never force-push.
- Decide everything yourself; never ask.
