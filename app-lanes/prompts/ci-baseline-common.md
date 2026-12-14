# Lane ci-baseline-common (Ruben, 14 Dec 2026: main fully green first)

On 14 Dec a full code-quality.yml run was dispatched on main in all 20 fleet apps (workflow_dispatch, ~11:25Z). Every app is red, on nearly the same jobs, which points at shared causes rather than 20 app bugs. Seen in dossiq and larpinq: `Security (composer)`: "composer install did not succeed in 3 attempts"; `Hydra Gates`: "the hydra-gates checkout at ref ... has no ..." / "hydra-gates-ref ... does not contain"; `Integration Tests (Newman)`: "Failed to enable required additional app ... ENVIRONMENT failure"; `Frontend Check (<script>)`: "npm script ... is listed in this repo's frontend-checks input but does not exist in package.json"; plus Quality Report / SBOM / Features Extract in some apps.

Task:
1. For each of the 20 apps read the failing jobs of that run (`gh run list -R ConductionNL/<app> --workflow code-quality.yml --branch main --event workflow_dispatch -L 1`, `gh run view <id> --log-failed`). Group the failures by cause. Write accounts/ci-baseline/COMMON.md: one section per shared cause (which jobs, which apps, the evidence line, the root cause, the fix and its PR), and a list per app of the failures that are NOT shared.
2. Fix each shared cause where it lives: the reusable workflows and hydra-gates in ConductionNL/.github (PR from `feature/<short-name>` to main; Ruben merges .github), or one identical change across the apps' caller files (one PR per app from `feature/<short-name>`, MERGE PLEASE). Fix causes, never by disabling, excluding or weakening a gate.
3. After a fix lands, dispatch code-quality.yml on main for the affected apps once and record the result in COMMON.md.
4. Say the lane is finished when no shared cause is left open; the main-green-<app> lanes then take the app-specific rest.
Rules: accounts/WORKER.md, accounts/BRANCH-MODEL.md. No [skip ci].
