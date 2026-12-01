#!/bin/bash
# swap.sh <checkout>: copy its js/ into the served app, restart php-fpm, flush Redis
rsync -a --delete "$1/js/" /srv/nc/apps/openregister/js/ && chown -R www-data:www-data /srv/nc/apps/openregister/js
pkill -x php-fpm8.4; sleep 1; php-fpm8.4 -D; redis-cli -s /run/redis.sock flushall >/dev/null; sleep 1
curl -s -o /dev/null http://localhost:8081/status.php
