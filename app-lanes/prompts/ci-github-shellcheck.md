# Lane ci-github-shellcheck (coordinator, 14 Dec 2026)

ConductionNL/.github's ShellCheck job is red for every PR that touches a .sh file (queue 2026-12-14T17:26:54Z new-unit-bounds NOTE): the workflow installs ShellCheck 'stable', and a newer release reports SC2337 (about 141 sites) and SC2336 (about 17) in existing scripts; last green 2 Dec. It blocks .github#1062 and any later .sh change.

1. Attach ConductionNL/.github, branch `feature/fix-shellcheck-sc2336-sc2337` from main. Run the same ShellCheck version the workflow gets (`shellcheck --version`, download the release binary if needed) over the files the workflow checks and fix every SC2336/SC2337 site in the scripts themselves. Do not disable those codes, do not add `# shellcheck disable`, and do not narrow the file set. Pinning the workflow to a fixed ShellCheck version (instead of 'stable') is allowed in the same PR so the next release cannot turn it red again, but only together with the fixes.
2. Check each touched script still runs (`bash -n`, and run any script that has a test under the repo's tests).
3. PR to main, no [skip ci], queue line `- <UTC> ci-github-shellcheck (pool <WORKER>) MERGE PLEASE ConductionNL/.github#<n> <sha8> ...` (.github is ruleset-blocked for pool workers: the laptop merges). Then comment on .github#1062 that it only needs main merged in once this lands.
4. When the PR is open with a green ShellCheck job, say the lane is finished.
Rules: accounts/WORKER.md, accounts/BRANCH-MODEL.md. No [skip ci].
