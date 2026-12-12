# Lean entry point for the objects API

OpenRegister can answer API consumers' object reads (and, optionally, creates) without loading every other
Nextcloud app on each request. The decision and its limits are in
`openspec/architecture/adr-015-lean-api-entry-point.md`.

It is off by default and needs two things: a web-server rule and a switch.

## 1. Route the lean URLs to `lean.php`

Only paths below `/apps/openregister/api/v2/objects/` go to the lean entry point. Everything else stays as it
is. Adjust the path if your apps live in another apps directory (for example `custom_apps`).

Apache, in the Nextcloud `<VirtualHost>` or the root `.htaccess`, before Nextcloud's own rewrite rules:

```apache
RewriteEngine On
RewriteRule ^/?(?:index\.php/)?apps/openregister/api/v2/objects/ /apps/openregister/lean.php [QSA,L]
```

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

## 3. Optional: boot without the rest of Nextcloud and without a session

With the switch above, a lean request still runs Nextcloud's full `OC::init()` (every app's registration,
a PHP session, the server checks). It can skip that as well. In `config/config.php`:

```php
'openregister.lean_boot' => true,
```

A read (list, search, show) then registers only core, OpenRegister, the authentication apps and the apps that
listen to an OpenRegister event. A create (with `lean_api_create` on) registers every app and hook as usual
but skips the session and the browser checks. Neither starts a PHP session or sends a cookie. Both answer
`X-OpenRegister-Entry: lean-minimal`. It needs:

- Nextcloud 34, installed, not in maintenance, no upgrade pending;
- the requested host written out in `trusted_domains` (no wildcard; not behind `overwritehost` or
  `trusted_proxies`);
- a writable data directory: OpenRegister keeps a copy of Nextcloud's `lib/base.php` without its last line in
  `<datadirectory>/openregister_lean/` (on the official Docker image also a copy of `config/apps.config.php` with
  `OC::$SERVERROOT` written out, because that file cannot be read before Nextcloud is loaded);
- one normal request to OpenRegister after every app change, which records which apps listen to OpenRegister
  events and how many listeners each event has.

When any of these does not hold, the listener counts differ from the recorded ones, or a read asks for
`_extend`, the request boots Nextcloud completely and is answered as before. Why each skipped part is safe is in
ADR-015, Rules 2a and 2b.

A JWT create is accepted by Nextcloud's CSRF check only as an OCS request, on both entry points: send
`OCS-APIRequest: true` with it.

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
