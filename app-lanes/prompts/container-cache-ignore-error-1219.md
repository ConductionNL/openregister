# Lane container-cache-ignore-error-1219: the container-image workflow must not fail on a read-only GHA cache token

Measured 19 Dec 2026 (pool cx-7): the Container image job fails on openregister and pipelinq main with `cache write denied: token has no writable scopes` from docker/build-push-action's `cache-to: type=gha`. pipelinq#5416 fixes it by adding `ignore-error=true` to `cache-to`.

## Do
- Make the same one-line change (`cache-to: type=gha,mode=max,ignore-error=true`, keeping the existing options) in the container-image workflow of every ConductionNL app repo that has one: at least openregister, integriq, larpinq, filinq and thematiq. Check every fleet repo with `gh api repos/ConductionNL/<repo>/contents/.github/workflows`. Use one PR per repo to main, `feature/container-cache-ignore-error`.
- ConductionNL/.github `templates/app-deploy/workflows/container-image.yml`: open the PR there too, and hand it back as `MERGE PLEASE Ruben .github#<n>`. Only Ruben merges .github.
- No code changes beyond that line. Verification is the workflow run on the PR.

Finished when every repo's PR is READY and the .github PR is open. Then create accounts/done/container-cache-ignore-error-1219.

Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. No Co-Authored-By, Signed-off-by or Assisted-by trailers. Kill processes by PID only. Hand back each PR as `READY <repo>#<pr> container-cache-ignore-error-1219` in COORDINATOR-QUEUE.md.
