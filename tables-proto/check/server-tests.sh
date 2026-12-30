#!/bin/bash
S=/tmp/claude-0/-home-user/24b62176-082e-584c-be70-3be2d10894af/scratchpad; W=/opt/nextcloud-35/custom_apps/tables
pr=$1; br=$2; cd $W || exit 1
git checkout -q --detach -f origin/$br || { echo -e "$pr\t$br\tcheckout-failed"; exit; }
php -d memory_limit=1G /opt/nextcloud-35/occ migrations:migrate tables > $S/logs/$pr/migrate.log 2>&1 || mig=fail
ok=0; bad=""; : > $S/logs/$pr/srv.log
for t in $(grep -E '^tests/unit/.*Test\.php$' $S/logs/$pr/files); do
  php -d memory_limit=1G vendor/bin/phpunit -c tests/unit/phpunit.xml --no-coverage $t > $S/logs/$pr/pu-srv.tmp 2>&1
  cat $S/logs/$pr/pu-srv.tmp >> $S/logs/$pr/srv.log
  if grep -qE '^OK' $S/logs/$pr/pu-srv.tmp || { grep -qE '^Tests: ' $S/logs/$pr/pu-srv.tmp && ! grep -qE '^Tests: .*(Errors|Failures):' $S/logs/$pr/pu-srv.tmp; }; then ok=$((ok+1)); else bad="$bad $(basename $t .php)"; fi
done
echo -e "$pr\t$br\tmigrate=${mig:-ok}\tok=$ok\tfailing=[${bad# }]"
