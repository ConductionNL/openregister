#!/bin/bash
# cssab.sh <variantA.css> <variantB.css> <rounds> <paths...>: interleaved A/B of OR's linked library sheet
A=$1; B=$2; R=$3; shift 3
export PERF_JS=/home/user/openregister/node_modules/@conduction/nextcloud-vue/testing/performance.js
for r in $(seq $R); do for v in A B; do f=$A; [ $v = B ] && f=$B
  cp $f /srv/nc/apps/openregister/css/nextcloud-vue.css; chown www-data /srv/nc/apps/openregister/css/nextcloud-vue.css
  echo "== round $r $v"; (cd ~/perf && node survey.js 5 "$@" 2>&1 | grep totals | sed 's/req=.*//')
done; done
