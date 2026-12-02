#!/bin/bash
# ab.sh <rounds> <paths...>: interleaved A (/srv/or-main) / B (/srv/or-b), survey totals + CDP task time
R=$1; shift
export PERF_JS=/home/user/openregister/node_modules/@conduction/nextcloud-vue/testing/performance.js
for r in $(seq $R); do for v in main b; do
  bash ~/q/bin/perf/swap.sh /srv/or-$v/ >/dev/null 2>&1
  echo "== round $r $v"; (cd ~/perf && node survey.js 5 "$@" 2>&1 | grep totals | sed 's/ req=.*//'; node metrics.js 5 "$@" 2>&1 | grep -v dashboard/)
done; done
