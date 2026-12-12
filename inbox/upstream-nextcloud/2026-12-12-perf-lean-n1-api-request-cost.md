# Upstream proposal drafts: per-request cost of API calls (Nextcloud 34)

Drafted by perf-lean-n1 on 12 Dec 2026 for Ruben to file upstream (he files them himself). Measured on a
local NC34 instance (php -S, sqlite, APCu, 29 apps) with OpenRegister answering a consumer JWT; figures are
kept out of this file on purpose and are available on request. Each item is independent.

## 1. RegistrationContext drains its queues in quadratic time

`OC\AppFramework\Bootstrap\RegistrationContext::delegate*Registrations()` empties each queue with
`while (($registration = array_shift($this->X)) !== null)` (seven loops: event listeners, services, aliases,
parameters, middlewares and more). `array_shift()` renumbers the remaining packed array on every call, so a
queue of n entries costs O(n^2). It runs on every request, for every app, in
`Coordinator::runInitialRegistration()` (`bootstrap:register_apps:apply`). With one app that registers many
aliases or listeners (OpenRegister: about 1500 aliases and 300 listeners), the apply step costs more than that
app's whole `register()`.

Proposed change (same behaviour, linear):

```php
$services = $this->services;
$this->services = [];
foreach ($services as $registration) {
	// body unchanged
}
```

for each of the queues. The arrays are only ever appended to before delegation, and each delegate method
is called once, so reading them once and clearing them keeps the semantics (including "a registration is
consumed once").

OpenRegister works around it now by registering its aliases on its own container during `register()`.

## 2. A request authenticated by a bearer token still starts and writes a PHP session

For an API client that sends `Authorization: Bearer ...` and no session cookie, `OC::init()` still opens the
session handler and writes the (encrypted) session at least twice, for a session no one will ever send back:

- `ContentSecurityPolicyNonceManager::getNonce()` asks `CsrfTokenManager::getToken()`, which generates and
  stores a CSRF secret in the session;
- `OC_Util::checkServer()` stores `checkServer_succeeded` in the session.

Each write goes through `CryptoSessionData` (key derivation and encryption) and the session handler (for
Redis: a write per request). Under load this is the largest single CPU item of a token request after the
app code itself, and it adds one session entry per request to the session store.

Proposed change: when a request carries no session cookie and authenticates with a bearer/app token
(the same test `Session::tryTokenLogin()` already does), use the memory session (`OC\Session\Memory`, as for
CLI and cron) instead of the persistent one, so nothing is created, encrypted or written. A token client
cannot reuse a session anyway: the cookie is never sent back.

## 3. Every bearer token is looked up as an app token

`OC\User\Session::tryTokenLogin()` treats any `Bearer` value as a Nextcloud app token and queries
`oc_authtoken` for it. Apps that accept their own bearer tokens (a JWT for an API consumer, an OIDC access
token) pay that miss on every request, and it is often the request's first query, so it also carries the
database connect. Nextcloud generates its app tokens (and the OAuth2 tokens it stores as app tokens) from
letters and digits only, while a JWT always contains two dots. Proposed change: skip the lookup when the
value cannot be a token Nextcloud issued (for example, it contains a dot; to be checked against every token
generator in core and the shipped apps), or let an app claim bearer tokens of its own format before the
lookup.
