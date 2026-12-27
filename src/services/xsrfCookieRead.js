/**
 * The XSRF cookie read switch, apart from any axios client, so the global
 * script's axios shim (src/shims/nextcloud-axios-global.js) can apply it
 * without importing `@nextcloud/axios` through its own alias.
 *
 * Since axios 1.21 its XHR adapter reads the `XSRF-TOKEN` cookie through the
 * asynchronous `window.cookieStore.get()` before EVERY same-origin request;
 * Nextcloud never sets that cookie (it uses the `requesttoken` header), so
 * the read only delays `send()`. See axiosDefaults.js.
 *
 * @spec openspec/specs/frontend-store-client-state/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

/**
 * Turn off the XSRF cookie read on an axios client.
 *
 * @spec openspec/specs/frontend-store-client-state/spec.md
 * @param {{defaults: object}} client The axios client
 * @return {{defaults: object}} The same client
 */
export function withoutXsrfCookieRead(client) {
	client.defaults.withXSRFToken = false
	return client
}
