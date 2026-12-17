# Lane issue-link-convention (priority 5)

Ruben's decision, 17 Dec 2026: how PRs and commits refer to issues.
- **Our own tracking issues** (opened by Ruben's account or an automation for an OpenSpec change): `Closes #N` stays, as today, for the traceability chain.
- **Any issue someone else opened** (a colleague, a client, an outside contributor): `Refs #N`, never `Fixes`/`Closes`/`Resolves` (any casing, any tense), in the PR body or in any commit message. GitHub closes on merge under Ruben's account; the reporter closes after checking. Trigger: thematiq#3542-#3545 (Robert Zondervan) were closed by our `Fixes #n` commits on 17 Dec.

Do, as one PR per repo on main from a `feature/` head, plain sentences, no em-dashes:
1. **ConductionNL/hydra**: `.claude/skills/create-pr/SKILL.md` (around `Closes #{TRACKING_ISSUE}`, line ~350) and `references/git-host.md`; `.claude/skills/opsx-pipeline/templates/pr-body-template.md` (line ~36). State the split; before writing a keyword, check the author with `gh issue view <n> --json author`.
2. **ConductionNL/.github**: `docs/WayOfWork/contributing.md` (line ~163), `docs/hydra/agentic-workflow.md` (lines ~239, ~258), `docs/iso/code.md` (lines ~215, ~744-750: the traceability chain holds for tracking issues; for a reported issue the chain is `Refs #N` plus the reporter closing).
3. **The check** (ConductionNL/.github, shared quality workflow or a hydra gate in `hydra-gates/`, whichever the PR-light CI rules allow, see memory note ci-light-on-prs: PRs run fast checks only): fail a PR when its body or any of its commit messages has a closing keyword (`(close|closes|closed|fix|fixes|fixed|resolve|resolves|resolved) #N`, also `owner/repo#N`) for an issue whose author is not the PR's author and not a bot/automation account. Message: "Use Refs #N: #N was opened by <login>; they close it." Unit-test the matcher (keyword variants, cross-repo refs, own vs someone else's issue). Roll it out the way the fleet's other gates roll out (caller workflows pick up the shared one).
Write `READY <repo>#<pr> <sha8>` per PR in COORDINATOR-QUEUE.md. The laptop verifies and merges.
Rules: accounts/WORKER.md (own clone, kill by PID, no AI trailers, never override refused checks).
