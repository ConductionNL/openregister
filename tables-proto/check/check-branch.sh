#!/bin/bash
# usage: check.sh <pr> <branch> <base>  -> one TSV line on stdout, logs in $S/logs/<pr>/
S=${S:-/tmp/tables-check}
W=$S/ncroot/apps/tables; pr=$1; br=$2; base=$3; L=$S/logs/$pr; mkdir -p $L
cd $W || exit 1
git checkout -q --detach -f origin/$br 2>$L/checkout.err || { echo -e "$pr\t$br\tcheckout-failed"; exit; }
mkdir -p lib/Vendor
mb=$(git merge-base origin/$base origin/$br 2>/dev/null || echo origin/$base)
git diff --name-only --diff-filter=AM $mb origin/$br > $L/files
deps=same; git diff --quiet $mb origin/$br -- package-lock.json composer.lock || deps=changed
php=$(grep -E '^(lib|appinfo)/.*\.php$' $L/files); tst=$(grep -E '^tests/unit/.*Test\.php$' $L/files); js=$(grep -E '^src/.*\.(js|vue|ts)$' $L/files)
lint=ok; for f in $php; do php -l $f >/dev/null 2>>$L/lint.log || lint=fail; done
ps=skip; if [ -n "$php" ]; then php vendor/bin/psalm.phar --no-cache --threads=4 --show-info=false --output-format=compact $php > $L/psalm.log 2>&1; n=$(grep -cE '\| ERROR' $L/psalm.log); nv=$(grep -E '\| ERROR' $L/psalm.log | grep -vc 'Vendor'); ps="$n err ($nv non-Vendor)"; fi
es=skip; if [ -n "$js" ]; then npx eslint $js > $L/eslint.log 2>&1 && es=ok || { e1=$(grep -cE ' error ' $L/eslint.log); git checkout -q --detach -f $mb; old=""; for f in $js; do [ -f $f ] && old="$old $f"; done; e0=0; [ -n "$old" ] && { npx eslint $old > $L/eslint-base.log 2>&1; e0=$(grep -cE ' error ' $L/eslint-base.log); }; git checkout -q --detach -f origin/$br; mkdir -p lib/Vendor; es="$e1 err (base $e0)"; }; fi
ut=skip; if [ -n "$tst" ]; then ok=0; srv=0; bad=""; : > $L/phpunit.log; for t in $tst; do TEST_MODE=local php vendor/bin/phpunit -c tests/unit/phpunit.xml --no-coverage $t > $L/pu.tmp 2>&1; cat $L/pu.tmp >> $L/phpunit.log; if grep -qE '^OK \(|^OK, but' $L/pu.tmp || { grep -qE '^Tests: ' $L/pu.tmp && ! grep -qE '^Tests: .*(Errors|Failures):' $L/pu.tmp; }; then ok=$((ok+1)); elif grep -qE 'Class "(OC|Test\\TestCase)" not found|Could not find path for tables' $L/pu.tmp && [ "$(grep -A1 -E '^[0-9]+\) ' $L/pu.tmp | grep -vE '^[0-9]+\)|^--' | grep -vcE 'Class "(OC|Test\\TestCase)" not found|OC\\|Could not find path')" -le 0 ]; then srv=$((srv+1)); else bad="$bad $(basename $t .php)"; fi; done; ut="files ok=$ok needs-server=$srv failing=[${bad# }]"; fi
npm run build > $L/build.log 2>&1 && bd=ok || bd=fail
echo -e "$pr\t$br\tdeps=$deps\tlint=$lint\tpsalm=$ps\teslint=$es\tunit=$ut\tbuild=$bd\tphp=$(echo $php|wc -w) js=$(echo $js|wc -w) tests=$(echo $tst|wc -w)"
