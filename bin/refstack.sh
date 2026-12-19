#!/usr/bin/env bash
# refstack.sh: bring up the sandbox reference stack for speed measurements
# (nginx admin-manual style + gzip, php-fpm 8.4 static + opcache, MariaDB, APCu local,
# Redis distributed + locking) with Nextcloud 34 at /srv/nc on http://localhost:8081.
# Usage: bash refstack.sh <nextcloud tarball> ; idempotent for the service starts.
# Packages first: apt-get install -y mariadb-server nginx php8.4-fpm php8.4-mysql php8.4-apcu
#   php8.4-redis php8.4-gd php8.4-zip php8.4-intl php8.4-mbstring php8.4-xml php8.4-curl
#   php8.4-bcmath php8.4-gmp redis-server
set -e
TARBALL=${1:?nextcloud tarball}
NC=/srv/nc
PHPV=8.4
if [ ! -f $NC/occ ]; then
  mkdir -p /srv && tar xjf "$TARBALL" -C /srv && mv /srv/nextcloud $NC
  mkdir -p /srv/ncdata
  chown -R www-data:www-data $NC /srv/ncdata
fi
# MariaDB
pgrep -x mariadbd >/dev/null || (mkdir -p /run/mysqld && chown mysql:mysql /run/mysqld && (mysqld_safe >/dev/null 2>&1 &) && sleep 5)
mysql -e "CREATE DATABASE IF NOT EXISTS nc CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci; CREATE USER IF NOT EXISTS 'nc'@'localhost' IDENTIFIED BY 'nc'; GRANT ALL ON nc.* TO 'nc'@'localhost'; FLUSH PRIVILEGES;"
# Redis
pgrep -x redis-server >/dev/null || redis-server --daemonize yes --unixsocket /run/redis.sock --unixsocketperm 777 --port 6379
# php-fpm: static pool, opcache without revalidation, pcov off, no Xdebug (the cloud setup script enables it
# for every SAPI in develop mode; it adds ~60 ms per request and ~250 ms per page, dd-8 19 Dec 2026)
rm -f /etc/php/$PHPV/fpm/conf.d/*xdebug*.ini
FPMCONF=/etc/php/$PHPV/fpm/pool.d/www.conf
sed -i -e 's/^pm = .*/pm = static/' -e 's/^pm.max_children = .*/pm.max_children = 8/' -e 's/^;clear_env = no/clear_env = no/' $FPMCONF
cat > /etc/php/$PHPV/fpm/conf.d/99-ref.ini <<'EOF'
memory_limit=1G
opcache.enable=1
opcache.memory_consumption=256
opcache.interned_strings_buffer=32
opcache.max_accelerated_files=50000
opcache.validate_timestamps=0
opcache.jit=off
apc.enable_cli=1
pcov.enabled=0
output_buffering=0
EOF
echo 'apc.enable_cli=1' > /etc/php/$PHPV/cli/conf.d/99-apcu-cli.ini
# nginx (Nextcloud admin manual, trimmed), gzip, mjs MIME
cat > /etc/nginx/sites-enabled/default <<'EOF'
upstream php-handler { server unix:/run/php/php8.4-fpm.sock; }
map $arg_v $asset_immutable { "" ""; default ", immutable"; }
server {
  listen 8081 default_server;
  server_name localhost;
  root /srv/nc;
  client_max_body_size 512M;
  gzip on; gzip_vary on; gzip_comp_level 4; gzip_min_length 256;
  gzip_types application/javascript text/javascript text/css application/json image/svg+xml application/wasm;
  include mime.types;
  types { text/javascript mjs; application/wasm wasm; }
  index index.php index.html /index.php$request_uri;
  location = / { if ( $http_user_agent ~ ^DavClnt ) { return 302 /remote.php/webdav/$is_args$args; } }
  location ^~ /.well-known { location = /.well-known/carddav { return 301 /remote.php/dav/; } location = /.well-known/caldav { return 301 /remote.php/dav/; } return 301 /index.php$request_uri; }
  location ~ ^/(?:build|tests|config|lib|3rdparty|templates|data)(?:$|/) { return 404; }
  location ~ ^/(?:\.|autotest|occ|issue|indie|db_|console) { return 404; }
  location ~ \.php(?:$|/) {
    rewrite ^/(?!index|remote|public|cron|core\/ajax\/update|status|ocs\/v[12]|updater\/.+|ocs-provider\/.+|.+\/richdocumentscode(_arm64)?\/proxy) /index.php$request_uri;
    fastcgi_split_path_info ^(.+?\.php)(/.*)$;
    set $path_info $fastcgi_path_info;
    try_files $fastcgi_script_name =404;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_param PATH_INFO $path_info;
    fastcgi_param modHeadersAvailable true;
    fastcgi_param front_controller_active true;
    fastcgi_pass php-handler;
    fastcgi_intercept_errors on;
    fastcgi_request_buffering off;
    fastcgi_max_temp_file_size 0;
  }
  location ~ \.(?:css|js|mjs|svg|gif|png|jpg|ico|wasm|tflite|map|ogg|flac)$ { try_files $uri /index.php$request_uri; add_header Cache-Control "public, max-age=15778463$asset_immutable"; access_log off; }
  location ~ \.woff2?$ { try_files $uri /index.php$request_uri; expires 7d; access_log off; }
  location /remote { return 301 /remote.php$request_uri; }
  location / { try_files $uri $uri/ /index.php$request_uri; }
}
EOF
mkdir -p /run/php
pkill -x php-fpm8.4 2>/dev/null || true; sleep 1; php-fpm$PHPV -D
nginx -t -q && (pgrep -x nginx >/dev/null && nginx -s reload || nginx)
# Install Nextcloud once
cd $NC
if ! sudo -u www-data php occ status 2>/dev/null | grep -q 'installed: true'; then
  sudo -u www-data php occ maintenance:install --database mysql --database-name nc --database-user nc --database-pass nc --admin-user admin --admin-pass admin --data-dir /srv/ncdata
  sudo -u www-data php occ config:system:set trusted_domains 1 --value=localhost:8081
  sudo -u www-data php occ config:system:set appstoreenabled --value=false --type=boolean
  sudo -u www-data php occ config:system:set memcache.local --value='\OC\Memcache\APCu'
  sudo -u www-data php occ config:system:set memcache.distributed --value='\OC\Memcache\Redis'
  sudo -u www-data php occ config:system:set memcache.locking --value='\OC\Memcache\Redis'
  sudo -u www-data php occ config:system:set redis host --value=/run/redis.sock
  sudo -u www-data php occ config:system:set redis port --value=0 --type=integer
  sudo -u www-data php occ config:system:set overwrite.cli.url --value=http://localhost:8081
  sudo -u www-data php occ config:system:set htaccess.RewriteBase --value=/
  sudo -u www-data php occ app:disable firstrunwizard || true
  # FINISH-ORDER DECISIONS 28 Nov: every deployment skips core's unsupported-browser check (-60..-190 ms per page)
  sudo -u www-data php occ config:system:set no_unsupported_browser_warning --value=true --type=boolean
  sudo -u www-data php occ background:cron
  pkill -x php-fpm8.4; sleep 1; php-fpm$PHPV -D
fi
curl -s -o /dev/null -w 'status.php %{http_code}\n' http://localhost:8081/status.php
