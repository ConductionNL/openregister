#!/bin/bash
# fresh-run.sh <branch>: fresh SQLite instance, enable tables from the branch, run its touched test files.
S=${S:-$PWD}; br=$1; W=$S/nc/apps/tables
cd /home/user/tables && timeout 200 git fetch -q origin $br:refs/remotes/origin/$br || { echo -e "$br\tfetch-failed"; exit; }
cd $W && git checkout -q --detach -f origin/$br && git clean -qfd -e vendor -e node_modules >/dev/null
COMPOSER_ALLOW_SUPERUSER=1 timeout 400 composer install --no-interaction --prefer-dist --no-progress -q >/dev/null 2>&1
cd $S/nc && rm -rf $S/ncdata && cp -a $S/ncdata.base $S/ncdata && cp $S/config.base.php config/config.php
php occ app:enable tables > $S/enable-${br//\//_}.log 2>&1 || en=fail
ok=0; bad=""; cd $W
for t in $(git diff --name-only $(git merge-base HEAD origin/proto/base) HEAD | grep -E '^tests/unit/.*Test\.php$'); do
  out=$(timeout 300 php -d memory_limit=1G vendor/bin/phpunit -c tests/unit/phpunit.xml --no-coverage $t 2>&1)
  echo "$out" >> $S/srv-${br//\//_}.log
  if echo "$out" | grep -qE '^OK'; then ok=$((ok+1)); else bad="$bad $(basename $t .php)"; fi
done
echo -e "$br\tenable=${en:-ok}\tok=$ok\tfailing=[${bad# }]"
