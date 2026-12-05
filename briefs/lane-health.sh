#!/bin/bash
# Lists every app lane with the age of its last log line; STALLED = >90 min and not DONE.
cd "$(dirname "$0")/.." && git fetch -q origin sig-pipeline/state && git merge -q --no-edit FETCH_HEAD >/dev/null 2>&1
now=$(date -u +%s)
for f in accounts/ALL-LANES/*.json; do l=$(basename $f .json); log=app-lanes/log/$l.md
  if [ ! -f $log ]; then echo "$l NOT-STARTED"; continue; fi
  last=$(git log -1 --format=%ct -- $log); age=$(( (now-last)/60 )); tail1=$(tail -1 $log | cut -c1-60)
  st=OK; [ $age -gt 90 ] && st=STALLED; grep -q '^DONE' $log && st=DONE
  echo "$l $st ${age}m :: $tail1"
done
