#!/bin/bash
cd /home/rubenlinde/or-lanes/wt-maillinks
t="$1"; n=$(echo "$t" | tr '/' '_')
php -d memory_limit=4G ./vendor/bin/phpunit --no-coverage --no-progress $t > .lane-logs/shards/$n.log 2>&1
echo "rc=$?" >> .lane-logs/shards/$n.log
