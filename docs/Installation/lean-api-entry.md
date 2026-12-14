# Lean entry point for the objects API

OpenRegister can answer API consumers' object reads (and, optionally, creates) without loading every other
Nextcloud app on each request. The decision and its limits are in
`openspec/architecture/adr-015-lean-api-entry-point.md`.

It is off by default and needs two things: a web-server rule and a switch.

## 1. Route the lean URLs to `lean.php`

Only paths below `/apps/openregister/api/v2/objects/` (also when the client writes them as
`/index.php/apps/...`) go to the lean entry point. Everything else stays as it is.

Use the apps directory OpenRegister is installed in. In the official `nextcloud` Docker image an app from the
app store lives in `custom_apps`, not `apps`; check with `ls apps/openregister custom_apps/openregister`.

Apache, in Nextcloud's root `.htaccess`, **above** the line `#### DO NOT CHANGE ANYTHING ABOVE THIS LINE ####`
(Nextcloud rewrites everything below that line on `occ maintenance:update:htaccess`) and below Nextcloud's own
`RewriteEngine on`:

```apache
<IfModule mod_rewrite.c>
  RewriteEngine on
  # OpenRegister lean entry (ADR-015). END, not L: see below.
  RewriteRule ^(?:index\.php/)?apps/openregister/api/v2/objects/ custom_apps/openregister/lean.php [QSA,END,E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
</IfModule>
```

Replace `custom_apps` by `apps` when the app lives in `apps`. Three details matter, each found on the official
`nextcloud:34-apache` image:

- **`END`, not `L`.** With `L`, Apache runs the root `.htaccess` again for the rewritten `lean.php` URL; with
  pretty URLs on (`htaccess.RewriteBase`), Nextcloud's front-controller rule then sends it to `index.php` and
  every v2 path answers 404. `END` stops rewriting for the request, and `REQUEST_URI` stays as the client sent
  it, which `lean.php` needs.
- **The `.htaccess`, not the server config.** In that image, rewrite rules in the server or `<VirtualHost>`
  config are not inherited by the document root, and rules in a `<Directory>` block are replaced by the
  `.htaccess` ones. The root `.htaccess` is the placement that works there. Outside that image a
  `<VirtualHost>` rule works too; there the pattern starts with `^/` and the target is the file path:
  `RewriteRule ^/(?:index\.php/)?apps/openregister/api/v2/objects/ /var/www/html/custom_apps/openregister/lean.php [QSA,END,E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]`.
- **The `Authorization` header.** `END` also skips the rest of Nextcloud's `.htaccess`, including its own
  `HTTP_AUTHORIZATION` line. The `E=` flag hands the Bearer token on (PHP sees it as
  `HTTP_AUTHORIZATION` or `REDIRECT_HTTP_AUTHORIZATION`); `lean.php` also reads it from `apache_request_headers()` under mod_php.
  Without the token a request falls back and is answered as an anonymous caller would be.

The image copies a fresh `.htaccess` over the old one when it upgrades Nextcloud: add the rule again after an
upgrade. Check that it took effect: a lean answer carries `X-OpenRegister-Entry: lean` or `lean-minimal`, and
`GET .../api/v2/objects/{register}/{schema}` with a consumer JWT returns the same objects as the `v1` URL.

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

### Optional: make the lean entry the default for API reads

Off by default. With it, clients that call the normal `/api/v1/objects/{register}/{schema}` and
`/api/v1/objects/{register}/{schema}/{id}` reads take the lean path without changing their URLs. Two parts:

1. A second web-server rule that sends **GET** requests on `/apps/openregister/api/v1/objects/` (and the
   `/index.php/apps/...` spelling) to `lean.php`, exactly like the v2 rule above but limited to GET
   (Apache: `RewriteCond %{REQUEST_METHOD} =GET` before the `RewriteRule`; nginx: a `location` with
   `if ($request_method = GET)` or a separate `location` block). Writes on v1 never go to the lean path.
2. The switch, on top of `lean_api_enabled`:

```bash
php occ config:app:set openregister lean_api_default --value=1
# and back:
php occ config:app:set openregister lean_api_default --value=0
```

While the switch is off, a v1 read that the rule sends to `lean.php` is answered by the full stack in the same
process, with `X-OpenRegister-Lean-Reason: lean_api_default off`. The same fallbacks as for v2 apply
(no consumer JWT, listener plan, upgrade pending, ...).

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

On the official Nextcloud image `config/apps.config.php` reads `OC::$SERVERROOT`, which needs Nextcloud loaded.
Earlier OpenRegister versions treated that config as unreadable there and silently served every lean read with
the step-1 boot (`X-OpenRegister-Entry: lean`); OpenRegister now reads that file from the copy described above.

### Why a request fell back

Every answer that did not take the minimal boot carries `X-OpenRegister-Lean-Reason`, naming the first check
that sent it elsewhere. An answer with `X-OpenRegister-Entry: lean-minimal` has no reason header. An answer
the normal Nextcloud stack gave (for example because an app that listens to OpenRegister events changed the
listener counts) carries `X-OpenRegister-Entry: full`, so a fallback is always visible.

| Reason | Meaning |
|---|---|
| `not a lean route` | another method or sub-route than list, search, show or create |
| `no consumer JWT` | no `Authorization: Bearer <jwt>` reached PHP (check the `E=HTTP_AUTHORIZATION` part of the rule) |
| `lean_boot off` | `openregister.lean_boot` is not `true` in `config.php` (step 1 serves) |
| `config needs Nextcloud loaded` | a `*.config.php` could not be read before boot, also not from the copy |
| `not installed or in maintenance`, `instance unavailable` | the instance is not serving |
| `unsupported Nextcloud version`, `unexpected base.php` | the minimal boot does not know this Nextcloud |
| `core upgrade pending`, `upgrade pending` | a core or app upgrade is pending |
| `host not literally trusted` | the host is not written out in `trusted_domains`, or `overwritehost` / `trusted_proxies` is set |
| `extend asked` | the read asks for `_extend` |
| `data directory not writable` | the copy of `base.php` cannot be kept |
| `listener plan not recorded`, `listener manifest` | no normal request since the last app change, or the listener counts differ |
| `app disabled`, `lean_api_enabled off`, `lean_api_create off` | OpenRegister or a switch is off |
| `init failed` | Nextcloud's own start-up failed; its front controller answers |

With `X-OpenRegister-Entry: lean` the reason says why step 1 answered instead of the minimal boot; without an
entry header the normal Nextcloud stack answered.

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
`X-OpenRegister-Entry: lean` (or `lean-minimal`), a fallback `X-OpenRegister-Entry: full`; every answer that did not take the minimal boot carries
`X-OpenRegister-Lean-Reason` (see above).

Answers are the same as on the `v1` path: same permissions (RBAC, multitenancy, purpose binding), same body,
same status. `v2` here selects the entry point; it is not a new API version.
