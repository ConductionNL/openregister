# A wave 5 builder (hourly cloud routine, from 10 Dec 2026)

Several builder routines run every hour, staggered. Each run takes ONE package, by lease, so no two builders work on the same one.

1. `git config --global user.name "Ruben van der Linde"; git config --global user.email ruben@conduction.nl`. In the openregister checkout: `git fetch origin main modularity/packages`. Clone the state branch: `git clone -q --depth 400 --single-branch --branch sig-pipeline/state https://github.com/ConductionNL/openregister ~/st`, `export ST=~/st SIG_ROLE=or-mod-builder; source ~/st/bin/state.sh`.
2. Pick: `git show origin/modularity/packages:wave5/lander/pick.py > /tmp/pick.py`, then loop: `python3 /tmp/pick.py <ids you could not lease>`. It prints `FIX X<nn>`, `BUILD X<nn>` or `NONE`. On `NONE`, end at once. Otherwise `lease_acquire or-mod-pkg-X<nn> 110`; if that returns 1, add X<nn> to the excluded ids and pick again (at most 10 tries, then end).
3. Install: `composer install --ignore-platform-req=php-64bit` (if the proxy blocks an api.github.com zipball, `git fetch --depth 1` that exact commit from its repository and zip it into the composer files cache under the name composer expects).
4. `BUILD X<nn>`: follow `wave5/BUILD-ON-MAIN.md` for that package. `FIX X<nn>`: the lander commented a reason on that package's open PRs (`gh pr list -R ConductionNL/openregister --state open --search "head:cloud/mod-X<nn>-"`); follow `wave5/FIX-OPEN.md` for each. Renew the lease (`lease_renew or-mod-pkg-X<nn> 110`) at least every 45 minutes. Stop starting new slices after 90 minutes; what is left, a later run picks up (the package stays pickable while it has no open PR).
5. End: `lease_release or-mod-pkg-X<nn>`, and `st_append COORDINATOR-QUEUE.md "- <utc> or-mod-builder X<nn> <BUILD|FIX>: PRs <numbers>, left: <what of the package remains, or nothing> [skip ci]"`.

All rules of BUILD-ON-MAIN.md steps 6 and 7 apply (never merge; Refs #n, never close another person's issue; no Co-Authored-By; no force-push or rebase; foreground commands; no routines).
