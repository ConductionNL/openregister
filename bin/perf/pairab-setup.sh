#!/usr/bin/env bash
# pairab-setup.sh "<php -d flags for master B>": a second php-fpm master (B) on :8082 beside the refstack's (A) on :8081,
# same Nextcloud, apps and DB, so pairab.py can alternate requests A/B (perf-K2 11 Dec 2026). CPU per request is logged by
# cpu-prepend.php (auto_prepend_file) to /tmp/cpu.log. Example: bash pairab-setup.sh "-d apc.serializer=igbinary"
set -e
B_FLAGS=${1:-}
D=/etc/php/8.4/fpm
sed -e 's#^include=.*#include='$D'/pool-b.d/*.conf#' -e 's#^error_log = .*#error_log = /var/log/php8.4-fpm-b.log#' $D/php-fpm.conf > $D/php-fpm-b.conf
mkdir -p $D/pool-b.d
sed -e 's#^\[www\]#[wwwb]#' -e 's#^listen = .*#listen = /run/php/php8.4-fpm-b.sock#' $D/pool.d/www.conf > $D/pool-b.d/www.conf
python3 - <<'PY'
s=open('/etc/nginx/sites-enabled/default').read()
open('/etc/nginx/sites-enabled/b','w').write(s.replace('upstream php-handler {','upstream php-handler-b {').replace('unix:/run/php/php8.4-fpm.sock','unix:/run/php/php8.4-fpm-b.sock').replace('listen 8081 default_server;','listen 8082;').replace('fastcgi_pass php-handler;','fastcgi_pass php-handler-b;'))
PY
nginx -t -q && nginx -s reload
sudo -u www-data php /srv/nc/occ config:system:set trusted_domains 2 --value=localhost:8082 >/dev/null
cp "$(dirname "$0")/cpu-prepend.php" /srv/cpu-prepend.php; echo "auto_prepend_file=/srv/cpu-prepend.php" > $D/conf.d/99-cpu.ini; touch /tmp/cpu.log; chmod 666 /tmp/cpu.log
pkill -x php-fpm8.4 || true; sleep 1; php-fpm8.4 -D; php-fpm8.4 -D -y $D/php-fpm-b.conf $B_FLAGS; sleep 1
for p in $(pgrep -f php-fpm) $(pgrep mariadbd) $(pgrep redis-server) $(pgrep nginx); do taskset -apc 2,3 $p >/dev/null; done
curl -s -o /dev/null -w 'A %{http_code}\n' localhost:8081/status.php; curl -s -o /dev/null -w 'B %{http_code}\n' localhost:8082/status.php
echo "now: node capture.js <page> <url-regex> > /srv/perf/dash-reads.json (session cookie + token), then taskset -c 0,1 python3 pairab.py 30"
