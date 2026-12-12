#!/usr/bin/env bash
# Land open wave 5 PRs on openregister main, one at a time, oldest first.
# Run from an openregister checkout with vendor/ and node_modules/ installed.
#   land.sh            every open PR whose branch is cloud/mod-X<nn>-*, cloud/mod-Y<nn>-* or cloud/mod-U<nn>-*
#   land.sh <pr>...    only these, in this order
#   DRY=1 land.sh ...  verify and push the catch-up, but do not merge
# Per PR: merge origin/main in, resolve the generated files, regenerate the maps, re-record the
# baselines (the edge baseline may only shrink; a modularity line must name a file the PR changes,
# or a contract under lib/Kernel/Contracts/, new or newly exposed; the unit shares may not rise),
# each judged against references measured fresh on main (mainref), verify, push, squash-merge at the
# verified head with [skip ci]. Anything else is skipped with a reason; the run goes on.
set -u
REPO=ConductionNL/openregister
GEN="scripts/component-map.csv sigrid.components.yaml sigrid.yaml tools/sig/deptrac/areas.yaml tools/sig/modularity-baseline.json tests/Unit/Architecture/component-dependency-baseline.json tools/sig/unit-baseline.json"
ARCH="tests/Unit/Architecture/ComponentDependencyRulesTest.php tests/Unit/Architecture/ComponentDefinitionTest.php tests/Unit/Architecture/DataProvidersAreAttributesTest.php"
CDB=tests/Unit/Architecture/component-dependency-baseline.json
who() { git -c user.name="Ruben van der Linde" -c user.email=ruben@conduction.nl "$@"; }
red() { echo "SKIP $p: $*"; RESULTS="$RESULTS\n$p SKIP $*"; }
ok() { vendor/bin/phpunit --no-coverage "$1" 2>&1 | grep -E '^(OK|Tests:)' | tail -1 | grep -qvE 'Failures|Errors'; }
stan() { [ -n "$1" ] && vendor/bin/phpstan analyse --no-progress --error-format=raw $1 2>/dev/null | sed -E 's/:[0-9]+:/:/' | sort -u; }
L=$(git rev-parse --absolute-git-dir)/lander; mkdir -p "$L"
# The references a PR is judged against, measured on main as it is now: work merged with [skip ci]
# outside this programme leaves the committed baselines behind, and a PR must only answer for its own diff.
mainref() {
	M=$L/main-$(git rev-parse origin/main)
	[ -f "$M/done" ] && return
	mkdir -p "$M"; git checkout -q --detach origin/main; git reset -q --hard
	python3 scripts/component-patterns.py >/dev/null 2>&1; python3 tools/sig/deptrac_areas.py >/dev/null 2>&1
	python3 scripts/component-deps.py --write-baseline >/dev/null 2>&1; cp $CDB "$M/cdb.json"
	cp tools/sig/modularity-baseline.json "$M/mod.json"; python3 tools/sig/modularity_check.py --write-baseline --baseline "$M/mod.json" >/dev/null 2>&1
	cp tools/sig/unit-baseline.json "$M/unit.json"; python3 tools/sig/unit_ratchet.py --write-baseline --reset --baseline "$M/unit.json" >/dev/null 2>&1
	git reset -q --hard; touch "$M/done"
}

if [ $# -eq 0 ]; then
	set -- $(gh api --paginate "repos/$REPO/pulls?state=open&per_page=100&sort=created&direction=asc" -q '.[]|select(.head.ref|test("^cloud/mod-[XYU][0-9][0-9]-"))|.number')
fi
RESULTS=""
for p in "$@"; do
	br=$(gh api "repos/$REPO/pulls/$p" -q 'select(.state=="open")|.head.ref')
	[ -n "$br" ] || { echo "$p not open"; continue; }
	git fetch -q origin main "+refs/heads/$br:refs/remotes/origin/$br" || { red "fetch failed"; continue; }
	mainref
	git checkout -q --detach origin/main
	git reset -q --hard
	files=$(git diff --name-only origin/main...origin/$br -- lib | grep '\.php$')
	before=$(stan "$(for f in $files; do [ -f "$f" ] && echo "$f"; done)")
	git checkout -q -B "$br" "origin/$br"
	if ! git merge -q --no-edit origin/main >/dev/null 2>&1; then
		bad=$(git diff --name-only --diff-filter=U | while read -r f; do case " $GEN " in *" $f "*) ;; *) echo "$f" ;; esac; done)
		if [ -n "$bad" ]; then git merge --abort; red "code conflict: $(echo $bad)"; continue; fi
		if git diff --name-only --diff-filter=U | grep -qx scripts/component-map.csv; then
			git show :2:scripts/component-map.csv > $L/cm.o; git show :1:scripts/component-map.csv > $L/cm.b; git show :3:scripts/component-map.csv > $L/cm.t
			git merge-file --union -p $L/cm.o $L/cm.b $L/cm.t > scripts/component-map.csv
		fi
		for f in $GEN; do git diff --name-only --diff-filter=U | grep -qx "$f" && [ "$f" != scripts/component-map.csv ] && git checkout -q --theirs -- "$f"; done
		git add $GEN; who commit -q --no-edit -m "Merge origin/main into $br [skip ci]" -m "Assisted-by: ClaudeCode:claude-opus-5-5"
	fi
	python3 scripts/component-patterns.py >/dev/null 2>&1; python3 tools/sig/deptrac_areas.py >/dev/null 2>&1
	python3 scripts/component-deps.py --write-baseline >/dev/null 2>&1
	grow=$(python3 -c "import json;a=json.load(open('$M/cdb.json'));b=json.load(open('$CDB'));print(' '.join(sorted(set(b['forbidden_edges'])-set(a['forbidden_edges']))))")
	if [ -n "$grow" ]; then git reset -q --hard; red "new component edges: $grow"; continue; fi
	python3 tools/sig/modularity_check.py --check --baseline "$M/mod.json" > $L/mod.txt 2>&1 || {
		own=$(git diff --name-only origin/main...HEAD)
		badm=$(grep -vE 'FAILED|stale row|lower the baseline|^pre-commit|^$' $L/mod.txt | while read -r l; do
			case "$l" in *"against the order"*|*" -> "*) echo "$l"; continue ;; *" lib/Kernel/Contracts/"*) continue ;; esac
			f=$(echo "$l" | grep -oE 'lib/[^ ]+\.php'); echo "$own" | grep -qx "$f" || echo "$l"; done)
		if [ -n "$badm" ]; then git reset -q --hard; red "modularity: $(echo $badm)"; continue; fi
	}
	python3 tools/sig/modularity_check.py --write-baseline >/dev/null 2>&1
	if ! python3 tools/sig/unit_ratchet.py --check --baseline "$M/unit.json" > $L/unit.txt 2>&1; then git reset -q --hard; red "unit ratchet: $(grep -E ' -> ' $L/unit.txt | head -3 | tr '\n' ';')"; continue; fi
	python3 tools/sig/unit_ratchet.py --write-baseline --reset >/dev/null 2>&1
	if ! git diff --quiet -- $GEN; then git add $GEN; who commit -q -m "chore(architecture): regenerate the maps and re-record the baselines on the merged tree [skip ci]" -m "Assisted-by: ClaudeCode:claude-opus-5-5"; fi
	# verify
	ch=$(git diff --name-only origin/main...HEAD)
	php=$(echo "$ch" | grep '\.php$' | while read -r f; do [ -f "$f" ] && echo "$f"; done)
	fail=""
	for f in $php; do php -l "$f" >/dev/null 2>&1 || fail="$fail lint:$f"; done
	libs=$(echo "$php" | grep '^lib/')
	newstan=$(comm -13 <(echo "$before") <(stan "$libs"))
	[ -z "$newstan" ] || fail="$fail phpstan:$(echo "$newstan" | head -3 | tr '\n' ';')"
	tests=$( { echo "$php" | grep '^tests/.*Test\.php$'; for f in $libs; do find tests/Unit -name "$(basename "$f" .php)*Test.php" 2>/dev/null; done; } | grep -v '^tests/Unit/Architecture/' | sort -u)
	for t in $tests; do [ -f "$t" ] && { ok "$t" || fail="$fail test:$t"; }; done
	for t in $ARCH; do ok "$t" || fail="$fail arch:$(basename "$t")"; done
	python3 tools/sig/modularity_check.py --check >/dev/null 2>&1 || fail="$fail modularity"
	python3 tools/sig/unit_ratchet.py --check >/dev/null 2>&1 || fail="$fail units"
	if [ -n "$fail" ]; then git reset -q --hard "origin/$br"; red "verify:$fail"; continue; fi
	git push -q origin "$br" 2>&1 | grep -v '^remote' || true
	h=$(git rev-parse HEAD)
	[ "${DRY:-0}" = 1 ] && { echo "DRY $p green at $h"; RESULTS="$RESULTS\n$p GREEN-DRY"; continue; }
	t=$(gh api "repos/$REPO/pulls/$p" -q .title)
	r=$(gh api -X PUT "repos/$REPO/pulls/$p/merge" -f merge_method=squash -f sha="$h" -f commit_title="$t (#$p) [skip ci]" -q .sha 2>&1)
	case "$r" in [0-9a-f]*) echo "LANDED $p ${r:0:10}"; RESULTS="$RESULTS\n$p LANDED ${r:0:10}" ;; *) red "merge refused: ${r:0:120}" ;; esac
	git fetch -q origin main
done
printf "RESULTS:%b\n" "$RESULTS"
