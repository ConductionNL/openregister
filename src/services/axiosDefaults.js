/*!
 * Send every `@nextcloud/axios` request at once, without first asking the
 * browser's Cookie Store for an XSRF cookie Nextcloud never sets.
 *
 * Since axios 1.21 its XHR adapter reads the `XSRF-TOKEN` cookie through the
 * asynchronous `window.cookieStore.get()` before EVERY same-origin request,
 * and only calls `send()` once that answers. Under a page load that answer
 * took 100-400 ms per request in Chrome (measured on OpenRegister's dashboard:
 * `open()` at 985 ms, `send()` at 1393 ms), so every API call of the page
 * started late. Nextcloud protects requests with the `requesttoken` header
 * that `@nextcloud/axios` already sends; there is no `XSRF-TOKEN` cookie to
 * read. `withXSRFToken: false` skips the read, so `send()` follows `open()`
 * synchronously again.
 *
 * Import this module FIRST in every page entry. The separately compiled
 * global script has its own client and gets the same setting through its
 * `@nextcloud/axios` alias (src/shims/nextcloud-axios-global.js), so axios
 * stays out of the script every Nextcloud page loads.
 *
 * @spec openspec/specs/frontend-store-client-state/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import axios from '@nextcloud/axios'
import { withoutXsrfCookieRead } from './xsrfCookieRead.js'

export { withoutXsrfCookieRead }

withoutXsrfCookieRead(axios)
