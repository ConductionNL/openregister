#!/bin/bash
# run2.sh <tag> <collection>... : run each collection N times (N=${N:-2}) with json reports into /tmp/nm/<tag>-<base>-<i>.json
tag=$1; shift
for c in "$@"; do b=$(basename $c .postman_collection.json)
  for i in $(seq 1 ${N:-2}); do php /srv/nc/occ security:bruteforce:reset 127.0.0.1 >/dev/null 2>&1; php /srv/nc/occ security:bruteforce:reset ::1 >/dev/null 2>&1;
    ~/w/newman/node_modules/.bin/newman run $c ${ENVFILE:+--environment $ENVFILE} ${ENVFILE:---env-var base_url=http://localhost:8080 --env-var admin_user=admin --env-var admin_password=admin} --reporters cli,json --reporter-json-export /tmp/nm/$tag-$b-$i.json > /tmp/nm/$tag-$b-$i.txt 2>&1; rc=$?
    a=$(grep -E '│ +assertions' /tmp/nm/$tag-$b-$i.txt | tr -s ' │' ' '); echo "$b run$i rc=$rc $a"
  done; done
