#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Conduction B.V.
# SPDX-License-Identifier: EUPL-1.2
#
# The rig tests/e2e/ci/credential-outside-vault.spec.ts runs against.
#
# The broker only talks to an https origin on port 443 with a registrable host
# name (OAuth2InstanceHost), and a proxied call only goes to the provider's own
# base URL. So both the vault and the upstream get a real host name here, mapped
# to 127.0.0.1 in /etc/hosts, behind one nginx on 443 with a self-signed
# certificate that only this Nextcloud is told to trust:
#
#   https://vault.example.com  -> an OpenBao dev server (KV v2 on `secret/`)
#   https://api.mollie.com     -> an echo answering with the headers it got
#
# The echo stands in for the provider, so nothing leaves the machine. Run it
# from the Nextcloud root (it calls `php occ`), as root or with sudo, with
# docker available. allow_local_remote_servers must be true, because the names
# resolve to 127.0.0.1. Where outbound https goes through a proxy (HTTPS_PROXY),
# the web server needs both names in NO_PROXY, or the proxy resolves them to
# the real hosts. Idempotent.
set -euo pipefail

RIG_DIR="${OUTSIDE_VAULT_RIG_DIR:-/tmp/or-outside-vault-rig}"
ROOT_TOKEN="${OUTSIDE_VAULT_ROOT_TOKEN:-or-e2e-root}"
BAO_IMAGE="${OPENBAO_IMAGE:-openbao/openbao:latest}"
NGINX_IMAGE="${NGINX_IMAGE:-nginx:alpine}"
VAULT_HOST="vault.example.com"
UPSTREAM_HOST="api.mollie.com"

SUDO=""
if [ "$(id -u)" -ne 0 ]; then
	SUDO="sudo"
fi

mkdir -p "${RIG_DIR}"
if [ ! -f "${RIG_DIR}/cert.pem" ]; then
	openssl req -x509 -newkey rsa:2048 -nodes -days 2 -subj "/CN=${VAULT_HOST}" \
		-addext "subjectAltName=DNS:${VAULT_HOST},DNS:${UPSTREAM_HOST}" \
		-keyout "${RIG_DIR}/key.pem" -out "${RIG_DIR}/cert.pem" 2> /dev/null
fi

cat > "${RIG_DIR}/nginx.conf" <<NGINX
events {}
http {
	server {
		listen 443 ssl;
		server_name ${VAULT_HOST};
		ssl_certificate /rig/cert.pem;
		ssl_certificate_key /rig/key.pem;
		location / {
			proxy_pass http://127.0.0.1:8200;
		}
	}
	server {
		listen 443 ssl;
		server_name ${UPSTREAM_HOST};
		ssl_certificate /rig/cert.pem;
		ssl_certificate_key /rig/key.pem;
		location / {
			default_type application/json;
			return 200 '{"authorization":"\$http_authorization","method":"\$request_method","uri":"\$request_uri"}';
		}
	}
}
NGINX

if ! docker ps --format '{{.Names}}' | grep -qx or-openbao; then
	docker rm -f or-openbao > /dev/null 2>&1 || true
	docker run -d --name or-openbao --network host --cap-add IPC_LOCK "${BAO_IMAGE}" \
		server -dev -dev-root-token-id="${ROOT_TOKEN}" -dev-listen-address=127.0.0.1:8200 > /dev/null
fi

if ! docker ps --format '{{.Names}}' | grep -qx or-vault-tls; then
	docker rm -f or-vault-tls > /dev/null 2>&1 || true
	docker run -d --name or-vault-tls --network host -v "${RIG_DIR}:/rig:ro" \
		-v "${RIG_DIR}/nginx.conf:/etc/nginx/nginx.conf:ro" "${NGINX_IMAGE}" > /dev/null
fi

for host in "${VAULT_HOST}" "${UPSTREAM_HOST}"; do
	if ! grep -qE "^127\.0\.0\.1[[:space:]]+${host}\$" /etc/hosts; then
		echo "127.0.0.1 ${host}" | ${SUDO} tee -a /etc/hosts > /dev/null
	fi
done

php occ security:certificates:import "${RIG_DIR}/cert.pem" > /dev/null

deadline=$(( SECONDS + 60 ))
until curl -sf --noproxy "${VAULT_HOST}" --cacert "${RIG_DIR}/cert.pem" "https://${VAULT_HOST}/v1/sys/health" > /dev/null; do
	if [ "${SECONDS}" -ge "${deadline}" ]; then
		echo "OpenBao did not answer on https://${VAULT_HOST} within 60s" >&2
		docker logs --tail 20 or-openbao >&2 || true
		docker logs --tail 20 or-vault-tls >&2 || true
		exit 1
	fi
	sleep 2
done

echo "OpenBao on https://${VAULT_HOST} (root token ${ROOT_TOKEN}), echo upstream on https://${UPSTREAM_HOST}"
