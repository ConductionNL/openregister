> **NO [skip ci] (Ruben, 14 Dec 2026):** never add [skip ci] to a commit, merge, PR title or queue line; workflows only run for main/stable*, so feature branches and the state branch start no runners. This overrides any [skip ci] instruction below.

# Lane branch-triage (Ruben, 14 Dec 2026: no stale branches)

Your args give LANE and REPOS. For each repo, accounts/triage/<repo>.txt lists branches that never had a PR but hold commits not on main. Decide each one, oldest first, and keep a log in app-lanes/log/<LANE>.md (one line per branch: branch, decision, reason).
1. Look at what the branch adds: `git log --oneline origin/main..origin/<branch>` and `git diff origin/main...origin/<branch> --stat`. Check whether main already has it (same change landed through another PR: `git log origin/main -S<distinctive line>`, or `git cherry origin/main origin/<branch>` showing '-').
2. Superseded, abandoned, a failed experiment or a duplicate: delete it (`git push origin --delete <branch>`) and log why.
3. Still useful and not on main: bring it into the branch model (accounts/BRANCH-MODEL.md). Coverage work gets a PR into feature/test-coverage, performance into feature/performance, restructuring/unit refactors into feature/refactoring (merge the latest feature branch into it first, verify like the matching lane, merge it yourself with a merge commit). A build change or fix gets a new branch `feature/<short-name>` at the same commit, a PR to main without [skip ci] and a MERGE PLEASE line. Then delete the old cloud/* branch.
4. When a repo's list is done, remove that file; when all your repos are done, say the lane is finished.
Rules: accounts/WORKER.md. Never delete a branch that has an open PR, a workstream branch, main, stable*, release/* or development/beta.
