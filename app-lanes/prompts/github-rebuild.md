# Lane github-rebuild-<part> (Ruben, 17 Dec 2026): rebuild old .github PRs on today's main

Read accounts/WORKER.md first. Ruben triaged the old ConductionNL/.github PRs on 17 Dec: these four are still wanted but conflict with main or fail checks. Rebuild each on a fresh branch from current main (do not reuse or force-push the old branch), open a NEW non-draft PR to main that names the old one ("Rebuild of #<n>"), close nothing yourself, and write `MERGE PLEASE (Ruben) .github#<new>` plus `SUPERSEDES .github#<old>` in COORDINATOR-QUEUE.md. Ruben merges .github. Run the existing self-tests (quality-resolve-probe / quality-selftest / the hydra-gates test scripts) before opening; gates stay diff-scoped (ADR-020); never weaken an existing gate.

## PART=l10n (old #782)
Gate 117: a shared check-l10n.js that also reports PHP and schema strings with no catalogue key as MISSING (not only unused keys). Read #782's diff for intent; make it diff-scoped; fix the 'Package invariants' check it broke.

## PART=attributes (old #900)
A shared php_attributes.py so the 7 docblock-walking gates step over whole (multi-line or stacked) PHP attributes when walking up to a docblock. Main has only gate 16's partial fix (#811 in check_spec_coverage.py); move that to the helper too. Tests per gate with a multi-line attribute fixture; fix 'Package invariants'.

## PART=mockregister (old #930)
generate_mock_register.py must keep the real register's `authorization` and property rules, so a demo import can never replace a register's access rules. Test that proves an imported mock keeps them.

## PART=deploy (old #928)
templates/app-deploy/: a shared per-app Docker image, compose file and Helm chart, wired as hooks into today's reusable release workflows (release.yml, release-beta.yml, release-stable.yml; they changed a lot since 11 Nov: blob-less checkout, per-branch concurrency). Opt-in per app; no app changes in this PR. Document it in docs/.

Touch accounts/done/$LANE when your PR is open.
