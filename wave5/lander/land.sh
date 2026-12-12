#!/usr/bin/env bash
# Land open wave 5/6/7 PRs on openregister main, oldest first, in verified batches.
# Run from an openregister checkout with vendor/ (and node_modules/ if a PR changes src/) installed.
#   land.sh            every open PR whose branch is cloud/mod-X<nn>-*, cloud/mod-Y<nn>-* or cloud/mod-U<nn>-*
#   land.sh <pr>...    only these, in this order
#   MODE=batch         the default: verified batches of up to BATCH PRs (default BATCH=5)
#   MODE=single        one PR at a time, the single-PR path for every PR (same as BATCH=1)
#   DRY=1 land.sh      everything except push and merge; a local ref (refs/lander/main) stands in for main
#   STOP_AFTER=45      minutes after which no new batch or PR is started
# Per PR: merge main in, resolve the generated files, regenerate the maps, re-record the baselines
# (the edge baseline may only shrink; a modularity line must name a file the PR changes, or a contract
# under lib/Kernel/Contracts/, new or newly exposed; the unit shares may not rise), each judged against
# references measured fresh on the base (refs), so work merged with [skip ci] outside this programme
# that leaves the committed baselines behind is not charged to a PR. Anything else is skipped with a reason.
# Batch mode: up to BATCH PRs whose changed lib files do not overlap are merged one after another onto
# main in a local integration chain (each step passes the per-PR checks above), and the chain's tip is
# verified once: php -l, phpstan against main, the touched tests, the architecture tests, modularity and
# unit checks. A red tip is split in halves until the failing PRs are found and skipped. Each verified PR
# then lands only if its branch merges with main without a code conflict and, with the generated files
# regenerated on that merge, has byte for byte the tree of its step in the verified chain (the edge
# baseline's generated_on stamp and the component map's row order aside); otherwise it
# goes through the single-PR path. Every landing is a squash-merge at the pushed head, [skip ci].
set -u
REPO=ConductionNL/openregister
GEN="scripts/component-map.csv sigrid.components.yaml sigrid.yaml tools/sig/deptrac/areas.yaml tools/sig/modularity-baseline.json tests/Unit/Architecture/component-dependency-baseline.json tools/sig/unit-baseline.json"
ARCH="tests/Unit/Architecture/ComponentDependencyRulesTest.php tests/Unit/Architecture/ComponentDefinitionTest.php tests/Unit/Architecture/DataProvidersAreAttributesTest.php"
CDB=tests/Unit/Architecture/component-dependency-baseline.json
TRAILER="Assisted-by: ClaudeCode:claude-opus-5-5"
MODE=${MODE:-batch}
BATCH=${BATCH:-8}
case "$MODE" in batch) ;; single) BATCH=1 ;; *) echo "MODE must be batch or single, not $MODE"; exit 2 ;; esac
DRY=${DRY:-0}
STOP_AFTER=${STOP_AFTER:-18}
T=$(git rev-parse --absolute-git-dir)/lander
AM=""
mkdir -p "$T"
START=$(date +%s)
RESULTS=""
who() { git -c user.name="Ruben van der Linde" -c user.email=ruben@conduction.nl "$@"; }
say() { echo "[$(date -u +%H:%M:%S)] $*"; }
skip() { say "SKIP $1: ${*:2}"; RESULTS="$RESULTS\n$1 SKIP ${*:2}"; }
late() { [ $(( ($(date +%s) - START) / 60 )) -ge "$STOP_AFTER" ]; }
ok() { vendor/bin/phpunit --no-coverage "$1" 2>&1 | grep -E '^(OK|Tests:)' | tail -1 | grep -qvE 'Failures|Errors'; }
# archset TEST: what an architecture test fails on, as failing test names and the items its assertSame([], ...) lists.
archset() { vendor/bin/phpunit --no-coverage "$1" 2>&1 | grep -E '^[0-9]+\) |^\+ +[0-9]+ => ' | sed -E 's/^[0-9]+\) //; s/^\+ +[0-9]+ => /+ /' | sort -u; }
stan() { [ -n "$1" ] && vendor/bin/phpstan analyse --no-progress --error-format=raw $1 2>/dev/null | sed -E 's/:[0-9]+:/:/' | sort -u; }
present() { for f in $1; do [ -f "$f" ] && echo "$f"; done; }
# touched_tests PHPFILES: the changed tests and the tests named after changed lib classes, architecture tests excluded.
touched_tests() {
	local f
	{ echo "$1" | grep '^tests/.*Test\.php$'; for f in $(echo "$1" | grep '^lib/'); do find tests/Unit -name "$(basename "$f" .php)*Test.php" 2>/dev/null; done; } \
		| grep -v '^tests/Unit/Architecture/' | sort -u | while read -r f; do [ -f "$f" ] && echo "$f"; done
}

git fetch -q origin main
if [ "$DRY" = 1 ]; then git update-ref refs/lander/main origin/main; MAIN=refs/lander/main; else MAIN=origin/main; fi

# refs BASE: set M to a directory holding the references a PR merged onto BASE is judged against:
# cdb.json, mod.json, unit.json. On main they are measured fresh (once per main commit); on a batch
# step they are that step's own committed baselines, which gates re-recorded on exactly that tree.
# On main it also records what each architecture test already fails on (arch-*), and sets AM to it.
refs() {
	local here t
	M=$T/ref-$(git rev-parse "$1")
	[ "$(git rev-parse "$1")" = "$(git rev-parse "$MAIN")" ] && AM=$M
	[ -f "$M/done" ] && return
	mkdir -p "$M"
	if [ "$(git rev-parse "$1")" != "$(git rev-parse "$MAIN")" ]; then
		git show "$1:$CDB" > "$M/cdb.json"; git show "$1:tools/sig/modularity-baseline.json" > "$M/mod.json"; git show "$1:tools/sig/unit-baseline.json" > "$M/unit.json"
		touch "$M/done"; return
	fi
	here=$(git rev-parse HEAD); git checkout -q --detach "$1"; git reset -q --hard
	python3 scripts/component-patterns.py >/dev/null 2>&1; python3 tools/sig/deptrac_areas.py >/dev/null 2>&1
	python3 scripts/component-deps.py --write-baseline >/dev/null 2>&1; cp $CDB "$M/cdb.json"
	cp tools/sig/modularity-baseline.json "$M/mod.json"; python3 tools/sig/modularity_check.py --write-baseline --baseline "$M/mod.json" >/dev/null 2>&1
	cp tools/sig/unit-baseline.json "$M/unit.json"; python3 tools/sig/unit_ratchet.py --write-baseline --reset --baseline "$M/unit.json" >/dev/null 2>&1
	for t in $ARCH; do archset "$t" > "$M/arch-$(basename "$t")"; [ -s "$M/arch-$(basename "$t")" ] && say "main already fails $(basename "$t"): $(head -3 "$M/arch-$(basename "$t")" | tr '\n' ';')"; done
	git reset -q --hard; git checkout -q --detach "$here"; touch "$M/done"
}

# merge_in REF SIDE MSG: merge REF into HEAD; conflicted generated files take SIDE's copy (ours/theirs),
# the component map takes the union. A conflict outside the generated files aborts and sets CONFLICT.
merge_in() {
	local bad
	CONFLICT=""
	who merge -q --no-edit -m "$3 [skip ci]" -m "$TRAILER" "$1" > "$T/merge.txt" 2>&1 && return 0
	# a merge that stops without conflicted files (no merge base, a refusing hook) leaves nothing to resolve
	if [ -z "$(git diff --name-only --diff-filter=U)" ]; then git merge --abort >/dev/null 2>&1; git reset -q --hard; CONFLICT="merge failed: $(grep -v '^$' "$T/merge.txt" | tail -1)"; return 1; fi
	bad=$(git diff --name-only --diff-filter=U | while read -r f; do case " $GEN " in *" $f "*) ;; *) echo "$f" ;; esac; done)
	if [ -n "$bad" ]; then git merge --abort; CONFLICT=$(echo $bad); return 1; fi
	if git diff --name-only --diff-filter=U | grep -qx scripts/component-map.csv; then
		git show :2:scripts/component-map.csv > "$T/cm.o"; git show :1:scripts/component-map.csv > "$T/cm.b"; git show :3:scripts/component-map.csv > "$T/cm.t"
		git merge-file --union -p "$T/cm.o" "$T/cm.b" "$T/cm.t" > scripts/component-map.csv
	fi
	for f in $GEN; do git diff --name-only --diff-filter=U | grep -qx "$f" && [ "$f" != scripts/component-map.csv ] && git checkout -q "--$2" -- "$f"; done
	git add $GEN; who commit -q --no-edit -m "$3 [skip ci]" -m "$TRAILER"
}

# gates BASE: HEAD is BASE with one PR merged in; M holds refs BASE. Regenerate the maps, refuse new
# component edges and modularity lines the PR does not own, check the unit ratchet, re-record the
# baselines, commit the generated files. Sets REASON on a refusal.
gates() {
	local own badm grow
	python3 scripts/component-patterns.py >/dev/null 2>&1; python3 tools/sig/deptrac_areas.py >/dev/null 2>&1
	python3 scripts/component-deps.py --write-baseline >/dev/null 2>&1
	grow=$(python3 -c "import json,sys;a=json.load(open(sys.argv[1]));b=json.load(open(sys.argv[2]));print(' '.join(sorted(set(b['forbidden_edges'])-set(a['forbidden_edges']))))" "$M/cdb.json" "$CDB")
	if [ -n "$grow" ]; then git reset -q --hard; REASON="new component edges: $grow"; return 1; fi
	python3 tools/sig/modularity_check.py --check --baseline "$M/mod.json" > "$T/mod.txt" 2>&1 || {
		own=$(git diff --name-only "$1" HEAD)
		badm=$(grep -vE 'FAILED|stale row|lower the baseline|^pre-commit|^$' "$T/mod.txt" | while read -r l; do
			case "$l" in *"against the order"*|*" -> "*) echo "$l"; continue ;; *" lib/Kernel/Contracts/"*) continue ;; esac
			f=$(echo "$l" | grep -oE 'lib/[^ ]+\.php'); echo "$own" | grep -qx "$f" || echo "$l"; done)
		if [ -n "$badm" ]; then git reset -q --hard; REASON="modularity: $(echo $badm)"; return 1; fi
	}
	python3 tools/sig/modularity_check.py --write-baseline >/dev/null 2>&1
	if ! python3 tools/sig/unit_ratchet.py --check --baseline "$M/unit.json" > "$T/unit.txt" 2>&1; then git reset -q --hard; REASON="unit ratchet: $(grep -E ' -> ' "$T/unit.txt" | head -3 | tr '\n' ';')"; return 1; fi
	python3 tools/sig/unit_ratchet.py --write-baseline --reset >/dev/null 2>&1
	if ! git diff --quiet -- $GEN; then git add $GEN; who commit -q -m "chore(architecture): regenerate the maps and re-record the baselines on the merged tree [skip ci]" -m "$TRAILER"; fi
	return 0
}

# regen: regenerate the maps and re-record the baselines on HEAD's tree, the same writes gates makes,
# in the same order, without its refusals (the tree is compared with a step gates already accepted).
regen() {
	python3 scripts/component-patterns.py >/dev/null 2>&1; python3 tools/sig/deptrac_areas.py >/dev/null 2>&1
	python3 scripts/component-deps.py --write-baseline >/dev/null 2>&1
	python3 tools/sig/modularity_check.py --write-baseline >/dev/null 2>&1
	python3 tools/sig/unit_ratchet.py --write-baseline --reset >/dev/null 2>&1
}

# verify BEFORE: full verification of HEAD against main; BEFORE is phpstan's output on main for the
# changed lib files. Sets FAIL.
verify() {
	local ch php libs newstan tests t f extra
	FAIL=""
	ch=$(git diff --name-only "$MAIN"...HEAD)
	php=$(present "$(echo "$ch" | grep '\.php$')")
	for f in $php; do php -l "$f" >/dev/null 2>&1 || FAIL="$FAIL lint:$f"; done
	libs=$(echo "$php" | grep '^lib/')
	newstan=$(comm -13 <(echo "$1") <(stan "$libs"))
	[ -z "$newstan" ] || FAIL="$FAIL phpstan:$(echo "$newstan" | head -3 | tr '\n' ';')"
	for t in $(touched_tests "$php"); do ok "$t" || FAIL="$FAIL test:$t"; done
	# an architecture failure main already has is not this PR's; refuse only what main does not fail on
	for t in $ARCH; do
		ok "$t" && continue
		extra=$(comm -23 <(archset "$t") <(cat "$AM/arch-$(basename "$t")" 2>/dev/null))
		[ -z "$extra" ] || FAIL="$FAIL arch:$(basename "$t"):$(echo "$extra" | head -2 | tr '\n' ';')"
	done
	python3 tools/sig/modularity_check.py --check >/dev/null 2>&1 || FAIL="$FAIL modularity"
	python3 tools/sig/unit_ratchet.py --check >/dev/null 2>&1 || FAIL="$FAIL units"
	[ -z "$FAIL" ]
}

# before_of TIP: phpstan's output on main for the lib files changed between main and TIP.
before_of() {
	local libs
	libs=$(git diff --name-only "$MAIN" "$1" -- lib | grep '\.php$')
	git checkout -q --detach "$MAIN"
	stan "$(present "$libs")"
	git checkout -q --detach "$1"
}

# land P BR: push HEAD to BR and squash-merge PR P at that head. In DRY mode only advance refs/lander/main.
land() {
	local h t r
	h=$(git rev-parse HEAD)
	if [ "$DRY" = 1 ]; then
		git update-ref refs/lander/main "$(git commit-tree "HEAD^{tree}" -p "$MAIN" -m "dry landing of #$1")"
		say "DRY $1 would land at ${h:0:10}"; RESULTS="$RESULTS\n$1 GREEN-DRY"; return 0
	fi
	git push -q origin "HEAD:refs/heads/$2" > "$T/push.txt" 2>&1 || { skip "$1" "push refused: $(grep -v '^remote' "$T/push.txt" | head -2 | tr '\n' ' ')"; return 1; }
	t=$(gh api "repos/$REPO/pulls/$1" -q .title)
	# GitHub recomputes mergeability after a push and refuses the merge until it has, and other work lands on
	# main every minute or two. Wait for the verdict; when main moved only in files this PR does not touch
	# (generated files included), merge that main in, push again and retry; any overlap ends the attempt.
	local m0 i j moved mine
	m0=$(git rev-parse "$MAIN")
	for i in 1 2 3 4 5 6 7 8; do
		for j in 1 2 3 4 5 6; do [ "$(gh api "repos/$REPO/pulls/$1" -q .mergeable)" = null ] || break; sleep 5; done
		r=$(gh api -X PUT "repos/$REPO/pulls/$1/merge" -f merge_method=squash -f sha="$h" -f commit_title="$t (#$1) [skip ci]" -q .sha 2>&1)
		case "$r" in [0-9a-f]*) break ;; esac
		grep -qE 'not mergeable|merge conflicts|Base branch was modified|Head branch was modified' <<<"$r" || break
		git fetch -q origin main
		if [ "$(git rev-parse origin/main)" != "$m0" ] && ! git merge-base --is-ancestor origin/main "$h"; then
			moved=$(git diff --name-only "$m0" origin/main | sort -u)
			mine=$( { git diff --name-only "$m0" "$h"; echo "$GEN" | tr ' ' '\n'; } | sort -u)
			[ -z "$(comm -12 <(echo "$moved") <(echo "$mine"))" ] || break
			who merge -q --no-edit -m "Merge origin/main into $2" origin/main >/dev/null 2>&1 || { git merge --abort 2>/dev/null; break; }
			git push -q origin "HEAD:refs/heads/$2" >/dev/null 2>&1 || break
			h=$(git rev-parse HEAD); m0=$(git rev-parse origin/main)
			say "$1: main moved in $(echo "$moved" | grep -c .) files this PR does not touch; merged it in and retrying"
		fi
		sleep 5
	done
	git fetch -q origin main
	case "$r" in [0-9a-f]*) say "LANDED $1 ${r:0:10}"; RESULTS="$RESULTS\n$1 LANDED ${r:0:10}" ;; *) skip "$1" "merge refused: ${r:0:120}"; return 1 ;; esac
}

# single P: the single-PR path.
single() {
	local p=$1 br=${BR[$1]} files before
	# like the original lander: a real run takes main and the branch fresh for every PR
	[ "$DRY" = 1 ] || git fetch -q origin main "+refs/heads/$br:refs/remotes/origin/$br" || { skip "$p" "fetch failed"; return; }
	git checkout -q --detach "$MAIN"; git reset -q --hard; refs "$MAIN"
	files=$(git diff --name-only "$MAIN"...origin/"$br" -- lib | grep '\.php$')
	before=$(stan "$(present "$files")")
	git checkout -q -B "$br" "origin/$br"
	merge_in "$MAIN" theirs "Merge origin/main into $br" || { skip "$p" "code conflict: $CONFLICT"; return; }
	gates "$MAIN" || { skip "$p" "$REASON"; return; }
	verify "$before" || { git reset -q --hard "origin/$br"; skip "$p" "verify:$FAIL"; return; }
	land "$p" "$br"
}

# main_conflicts REF: the files outside the generated ones that conflict when REF is merged with main.
main_conflicts() {
	git merge-tree --write-tree --name-only "$MAIN" "$1" 2>/dev/null | sed -n '2,/^$/p' | grep . | while read -r f; do case " $GEN " in *" $f "*) ;; *) echo "$f" ;; esac; done
}

# build START PR...: merge each PR in turn onto START, each step through gates. Sets BMEM (members that
# made it) and BCHAIN (the commit after each member). A PR that conflicts with an earlier member is
# put in DROP for a later batch; one that conflicts with START itself is skipped.
build() {
	local start=$1 prev p br mc bad t; shift
	BMEM=""; BCHAIN=""
	git checkout -q --detach "$start"; git reset -q --hard
	for p in "$@"; do
		br=${BR[$p]}; prev=$(git rev-parse HEAD); refs "$prev"
		if ! merge_in "origin/$br" ours "Merge #$p ($br) into the batch"; then
			if [ "$prev" = "$(git rev-parse "$MAIN")" ]; then skip "$p" "code conflict: $CONFLICT"
			elif mc=$(main_conflicts "origin/$br"); [ -n "$mc" ]; then skip "$p" "code conflict: $(echo $mc)"
			else say "drop $p from this batch: conflicts with an earlier member ($CONFLICT)"; DROP="$DROP $p"; fi
			continue
		fi
		if ! gates "$prev"; then git reset -q --hard "$prev"; skip "$p" "$REASON"; continue; fi
		# this PR's own tests first, so one red PR does not cost the whole batch a verify-and-split round
		bad=""
		for t in $(touched_tests "$(present "$(git diff --name-only "$MAIN"..."origin/$br" | grep '\.php$')")"); do ok "$t" || { bad=$t; break; }; done
		if [ -n "$bad" ]; then git reset -q --hard "$prev"; skip "$p" "verify: test:$bad"; continue; fi
		BMEM="$BMEM $p"; BCHAIN="$BCHAIN $(git rev-parse HEAD)"
	done
}

# settle PR...: verify GOOD_TIP plus these PRs; on red split them in halves. Afterwards GOOD_TIP is the
# largest verified tree, GOOD_MEM its PRs and GOOD_CHAIN the commit after each of them.
settle() {
	local tip=$GOOD_TIP chain=$GOOD_CHAIN mem=$GOOD_MEM head bm bc before n left right
	build "$tip" "$@"
	[ -n "$BMEM" ] || return 0
	bm=$BMEM; bc=$BCHAIN; head=$(git rev-parse HEAD)
	before=$(before_of "$head")
	say "verify$bm"
	if verify "$before"; then GOOD_TIP=$head; GOOD_CHAIN="$chain$bc"; GOOD_MEM="$mem$bm"; say "green$bm"; return 0; fi
	say "red$bm:$FAIL"
	set -- $bm
	if [ $# -eq 1 ]; then skip "$1" "verify:$FAIL"; return 0; fi
	n=$(( $# / 2 )); left="${*:1:n}"; right="${*:n+1}"
	settle $left
	settle $right
}

if [ $# -eq 0 ]; then
	# page by hand: gh api --paginate can stop after the first page without saying so
	pg=1; all=""
	while :; do
		page=$(gh api "repos/$REPO/pulls?state=open&per_page=100&sort=created&direction=asc&page=$pg" -q '.[]|"\(.number) \(.head.ref)"') || break
		all="$all
$page"
		[ "$(echo "$page" | grep -c .)" -lt 100 ] && break
		pg=$((pg + 1))
	done
	# alternate unit PRs with wave 6 and wave 5 PRs (in that order), oldest first within each, so the
	# modularity waves are not starved by a long unit queue
	set -- $(paste -d' ' <(echo "$all" | awk '$2 ~ "^cloud/mod-U[0-9][0-9]-" {print $1}') \
		<(for w in Y X; do echo "$all" | awk -v w="$w" '$2 ~ "^cloud/mod-" w "[0-9][0-9]-" {print $1}'; done))
fi
declare -A BR LIBS HEADREF LASTSKIP
QUEUE=""
# head refs from the listing; PRs named on the command line are looked up one by one
while read -r n r; do [ -n "$n" ] && HEADREF[$n]=$r; done <<<"${all:-}"
for p in "$@"; do [ -n "${HEADREF[$p]:-}" ] || HEADREF[$p]=$(gh api "repos/$REPO/pulls/$p" -q 'select(.state=="open")|.head.ref'); done
# every branch in one fetch (one fetch per branch cost minutes); fall back to one by one if it fails
specs=$(for p in "$@"; do [ -n "${HEADREF[$p]}" ] && echo "+refs/heads/${HEADREF[$p]}:refs/remotes/origin/${HEADREF[$p]}"; done)
[ -z "$specs" ] || git fetch -q origin $specs 2>/dev/null || for sp in $specs; do git fetch -q origin "$sp" 2>/dev/null; done
# the latest "Lander skip" comment per PR, from one paged listing of the repository's recent comments
since=$(date -u -d '-5 days' +%Y-%m-%dT%H:%M:%SZ)
for pg in $(seq 1 40); do
	page=$(gh api "repos/$REPO/issues/comments?since=$since&sort=created&direction=desc&per_page=100&page=$pg" -q '.[]|"\(.issue_url|split("/")|last) \(.created_at) \(.body|test("^Lander skip"))"') || break
	[ -n "$page" ] || break
	while read -r n c k; do [ "$k" = true ] && [[ "$c" > "${LASTSKIP[$n]:-}" ]] && LASTSKIP[$n]=$c; done <<<"$page"
	[ "$(echo "$page" | grep -c .)" -lt 100 ] && break
done
for p in "$@"; do
	br=${HEADREF[$p]}
	[ -n "$br" ] || { echo "$p not open"; continue; }
	git rev-parse -q --verify "origin/$br" >/dev/null || { skip "$p" "fetch failed"; continue; }
	# a shallow checkout can cut main's history above the branch point: deepen main until they meet
	d=0; while ! git merge-base "$MAIN" "origin/$br" >/dev/null 2>&1 && [ $d -lt 5 ]; do git fetch -q --deepen=300 origin main; d=$((d + 1)); done
	git merge-base "$MAIN" "origin/$br" >/dev/null 2>&1 || { skip "$p" "no merge base with main"; continue; }
	# a PR skipped before and not pushed to since waits for its builder (RESKIP=1 tries it anyway)
	if [ "${RESKIP:-0}" != 1 ]; then
		last=${LASTSKIP[$p]:-}
		if [ -n "$last" ] && [[ "$last" > "$(git log -1 --format=%cI "origin/$br" | xargs -I{} date -u -d {} +%Y-%m-%dT%H:%M:%SZ)" ]]; then
			say "WAIT $p: skipped at $last, no push since"; continue
		fi
	fi
	BR[$p]=$br; LIBS[$p]=" $(git diff --name-only "$MAIN"...origin/"$br" -- lib | tr '\n' ' ')"
	QUEUE="$QUEUE $p"
done

if [ "$BATCH" -le 1 ]; then
	for p in $QUEUE; do
		late && { say "stop: $STOP_AFTER minutes used"; break; }
		s=$(date +%s); single "$p"; say "PR $p took $(( $(date +%s) - s ))s"
	done
else
	while [ -n "$(echo $QUEUE)" ]; do
		late && { say "stop: $STOP_AFTER minutes used"; break; }
		# take up to BATCH PRs, oldest first, whose lib files do not overlap
		pick=""; rest=""; seen=" "
		for p in $QUEUE; do
			clash=0
			for f in ${LIBS[$p]}; do case "$seen" in *" $f "*) clash=1 ;; esac; done
			if [ $clash = 0 ] && [ $(echo $pick | wc -w) -lt "$BATCH" ]; then pick="$pick $p"; seen="$seen${LIBS[$p]} "; else rest="$rest $p"; fi
		done
		s=$(date +%s); say "batch$pick"
		[ "$DRY" = 1 ] || git fetch -q origin main
		DROP=""; GOOD_TIP=$(git rev-parse "$MAIN"); GOOD_CHAIN=""; GOOD_MEM=""
		settle $pick
		say "verified$GOOD_MEM in $(( $(date +%s) - s ))s"
		# land the verified PRs in order; a branch whose merge with main differs from its verified step goes single
		i=0; chain=($GOOD_CHAIN)
		for p in $GOOD_MEM; do
			step=${chain[$i]}; i=$((i + 1)); br=${BR[$p]}
			git checkout -q -B "$br" "origin/$br"
			if merge_in "$MAIN" theirs "Merge origin/main into $br"; then
				regen
				# the edge baseline stamps the commit it was generated on, and a union-merged component map
				# orders its rows by merge direction: those two may differ only in that stamp and in row order,
				# every other file byte for byte; then the step's copies are taken, so the landed tree is the
				# verified one byte for byte
				if git diff --quiet "$step" -- . ":!$CDB" ":!scripts/component-map.csv" \
					&& diff -q <(grep -v '"generated_on"' "$CDB") <(git show "$step:$CDB" | grep -v '"generated_on"') >/dev/null \
					&& diff -q <(sort scripts/component-map.csv) <(git show "$step:scripts/component-map.csv" | sort) >/dev/null; then
					git checkout -q "$step" -- "$CDB" scripts/component-map.csv
					if ! git diff --quiet HEAD -- $GEN; then git add $GEN; who commit -q -m "chore(architecture): regenerate the maps and re-record the baselines on the merged tree [skip ci]" -m "$TRAILER"; fi
					if git diff --quiet HEAD "$step"; then land "$p" "$br"; continue; fi
				fi
				say "$p: merged branch differs from its verified step ($(git diff --name-only "$step" -- . | head -3 | tr '\n' ' ')), single-PR path"
			fi
			git reset -q --hard; single "$p"
		done
		say "batch$pick done in $(( $(date +%s) - s ))s"
		QUEUE="$DROP $rest"
	done
fi
git checkout -q --detach "$MAIN"
printf "RESULTS:%b\n" "$RESULTS"
