# Lean entry point for the objects API

OpenRegister can answer API consumers' object reads (and, optionally, creates) without loading every other
Nextcloud app on each request. The decision and its limits are in
`openspec/architecture/adr-015-lean-api-entry-point.md`.

It is off by default and needs two things: a web-server rule and a switch.

## 1. Route the lean URLs to `lean.php`

Only paths below `/apps/openregister/api/v2/objects/` go to the lean entry point. Everything else stays as it
is. Adjust the path if your apps live in another apps directory (for example `custom_apps`).

Apache, in the Nextcloud `<VirtualHost>` (the file path is that of `lean.php` in your apps directory):

```apache
RewriteEngine On
RewriteRule ^/(?:index\.php/)?apps/openregister/api/v2/objects/ /var/www/html/apps/openregister/lean.php [END,E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
```

`END` matters: with `L`, Nextcloud's own `.htaccess` rewrites `lean.php` to `index.php` and the lean path never
runs. `E=HTTP_AUTHORIZATION` passes the Bearer token on, as Nextcloud's `.htaccess` does for its own routes.

nginx, inside the Nextcloud `server` block, before the generic `location ~ \.php(?:$|/)` block:

```nginx
location ~ ^/(?:index\.php/)?apps/openregister/api/v2/objects/ {
    fastcgi_split_path_info ^(.+?\.php)(/.*)$;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root/apps/openregister/lean.php;
    fastcgi_param HTTP_AUTHORIZATION $http_authorization;
    fastcgi_param modHeadersAvailable true;
    fastcgi_param front_controller_active true;
    fastcgi_pass php-handler;
}
```

Keep `REQUEST_URI` as the client sent it: `lean.php` reads it to find the register, schema and object.

## 2. Switch it on

```bash
php occ config:app:set openregister lean_api_enabled --value=1
# Optional, creates as well:
php occ config:app:set openregister lean_api_create --value=1
```

## 3. Optional: the minimal bootstrap

```bash
php occ config:system:set openregister.lean_bootstrap --value=true --type=boolean
```

The lean path then boots without `OC::init()` and without a PHP session (ADR-015 Rule 7). A web server can
switch it per virtual host or request with the environment variable `OPENREGISTER_LEAN_BOOTSTRAP=on|off`
(for example `E=OPENREGISTER_LEAN_BOOTSTRAP:off` on the rewrite rule). It writes a copy of Nextcloud's
`lib/base.php` without its last line into `OPENREGISTER_LEAN_CACHE_DIR`, or into a private directory under the
system temp directory. A lean answer from it carries `X-OpenRegister-Entry: lean-minimal`.

## What it serves

| Request | Served lean when |
|---|---|
| `GET /apps/openregister/api/v2/objects/{register}/{schema}` (list, search) | `lean_api_enabled` is on and the caller sends a consumer JWT (`Authorization: Bearer <jwt>`) |
| `GET /apps/openregister/api/v2/objects/{register}/{schema}/{id}` | the same |
| `POST /apps/openregister/api/v2/objects/{register}/{schema}` | also `lean_api_create` is on, and the object write listeners equal those a normal request recorded since the last app change |

Every other request to those paths (another method, a sub-route, a session, Basic or app-password login, no
credential, maintenance mode) is answered by the normal Nextcloud stack, in the same PHP process, exactly as
`/apps/openregister/api/v1/objects/...` would answer it. A lean answer carries the header
`X-OpenRegister-Entry: lean`.

Answers are the same as on the `v1` path: same permissions (RBAC, multitenancy, purpose binding), same body,
same status. `v2` here selects the entry point; it is not a new API version.
