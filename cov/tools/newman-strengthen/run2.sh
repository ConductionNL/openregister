#!/bin/bash
# run2.sh <tag> <collection>... : run each collection N times (N=${N:-2}) with json reports into /tmp/nm/<tag>-<base>-<i>.json
tag=$1; shift
for c in "$@"; do b=$(basename $c .postman_collection.json)
  for i in $(seq 1 ${N:-2}); do
    ~/w/newman/node_modules/.bin/newman run $c --reporters cli,json --reporter-json-export /tmp/nm/$tag-$b-$i.json > /tmp/nm/$tag-$b-$i.txt 2>&1; rc=$?
    a=$(grep -E '│ +assertions' /tmp/nm/$tag-$b-$i.txt | tr -s ' │' ' '); echo "$b run$i rc=$rc $a"
  done; done
