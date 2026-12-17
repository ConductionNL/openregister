#!/bin/bash
# Central setup script for every Conduction cloud environment (Ruben, 17 Dec 2026). Do not paste a copy: set the
# environment's setup script to this one line, so every account always runs the latest version:
#   curl -fsSL https://raw.githubusercontent.com/ConductionNL/openregister/sig-pipeline/state/accounts/ENV-INSTALL.sh | bash
# Gives every lane what LIVE-LANE.md needs, once and cached: PHP modules, MariaDB, nginx, Redis,
# a Nextcloud 35 tarball unpacked at /opt/nextcloud-35 (production runs 35.0.x; /opt/nextcloud-34 stays as a symlink for old lane files), Playwright's Chromium and gitleaks.
# Each block is independent: one that fails does not stop the others.

export DEBIAN_FRONTEND=noninteractive
PHPV=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;' 2>/dev/null || echo 8.4)

# 1. Packages: PHP modules for Nextcloud, the reference stack, tools the gates use.
#    Ubuntu's PHP 8.3.6 is too old for psalm 7.16 (needs >= 8.3.16): take PHP 8.3 from the ondrej PPA.
apt-get update -q >/dev/null 2>&1
# The fleet requires PHP 8.4 since 16 Dec 2026; the sandbox image ships 8.3, so install 8.4 from ondrej/php.
# Non-PHP packages first, so a broken PPA can never block them.
apt-get update -q >/dev/null 2>&1
apt-get install -y -q mariadb-server postgresql nginx redis-server qpdf jq software-properties-common >/dev/null 2>&1 || echo "setup: base packages had errors"
add-apt-repository -y ppa:ondrej/php >/dev/null 2>&1
# In some sandboxes add-apt-repository writes an unreadable sources file (a PGP block); apt then refuses every
# install ('The list of sources could not be read'). Remove it rather than leave apt broken.
if ! apt-get update -q >/dev/null 2>&1; then
	for f in /etc/apt/sources.list.d/*; do grep -q 'BEGIN PGP' "$f" 2>/dev/null && rm -f "$f" && echo "setup: removed unreadable $f"; done
	apt-get update -q >/dev/null 2>&1 || echo "setup: apt sources still unreadable"
fi
PHPV=8.4
apt-get install -y -q \
	php$PHPV-fpm php$PHPV-mysql php$PHPV-pgsql php$PHPV-sqlite3 php$PHPV-gd php$PHPV-zip php$PHPV-intl \
	php$PHPV-mbstring php$PHPV-xml php$PHPV-curl php$PHPV-bcmath php$PHPV-gmp php$PHPV-apcu php$PHPV-redis \
	php$PHPV-cli php$PHPV-pcov php$PHPV-xdebug mariadb-server postgresql nginx redis-server qpdf jq >/dev/null 2>&1 || echo "setup: apt install had errors"
update-alternatives --set php /usr/bin/php$PHPV >/dev/null 2>&1 || true

# 2. pcov makes php -S and php-fpm about 5x slower and is only needed for coverage runs;
#    keep the module installed but off by default (phpunit --coverage can still pass -d pcov.enabled=1).
for d in /etc/php/$PHPV/cli/conf.d /etc/php/$PHPV/fpm/conf.d; do
	[ -d "$d" ] && echo "pcov.enabled=0" > "$d/99-pcov-off.ini"
done
echo "apc.enable_cli=1" > /etc/php/$PHPV/cli/conf.d/99-apcu-cli.ini 2>/dev/null
# nginx must serve .mjs as JavaScript, or module scripts fail to load.
grep -q "text/javascript mjs" /etc/nginx/nginx.conf 2>/dev/null ||
	sed -i 's#include /etc/nginx/mime.types;#include /etc/nginx/mime.types;\n\ttypes { text/javascript mjs; }#' /etc/nginx/nginx.conf

# 3. Nextcloud 35, unpacked once; lanes copy it: cp -a /opt/nextcloud-35 ~/nextcloud
if [ ! -f /opt/nextcloud-35/occ ]; then
	mkdir -p /opt && curl -sL https://download.nextcloud.com/server/releases/latest-35.tar.bz2 | tar xj -C /opt &&
		mv /opt/nextcloud /opt/nextcloud-35 || rm -rf /opt/nextcloud
fi
# Without Full network, download.nextcloud.com is unreachable but GitHub is not: the server repo commits its built
# dist/, so a tag plus the 3rdparty submodule is a working Nextcloud.
if [ ! -f /opt/nextcloud-35/occ ]; then
	git clone -q --depth 1 --branch v35.0.4 --recurse-submodules --shallow-submodules https://github.com/nextcloud/server /opt/nextcloud-35 ||
		echo "setup: Nextcloud download and GitHub clone both failed"
fi

[ -f /opt/nextcloud-35/occ ] && [ ! -e /opt/nextcloud-34 ] && ln -s /opt/nextcloud-35 /opt/nextcloud-34

# 4. Playwright's Chromium with its system libraries (e2e and perf specs).
npx -y playwright@1 install --with-deps chromium >/dev/null 2>&1 || echo "setup: playwright install failed"

# 5. gitleaks 8.30.0 for the merge gate's secret scan: the release binary, else go install.
if ! command -v gitleaks >/dev/null; then
	curl -sL https://github.com/gitleaks/gitleaks/releases/download/v8.30.0/gitleaks_8.30.0_linux_x64.tar.gz | tar xz -C /usr/local/bin gitleaks 2>/dev/null ||
		{ command -v go >/dev/null && GOBIN=/usr/local/bin go install github.com/zricethezav/gitleaks/v8@v8.30.0 >/dev/null 2>&1; } || echo "setup: gitleaks install failed"
fi

echo "setup: php $(php -r 'echo PHP_VERSION;'), $(ls -d /opt/nextcloud-35 2>/dev/null || echo 'no nextcloud'), gitleaks $(command -v gitleaks || echo missing)"
