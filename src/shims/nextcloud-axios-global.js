/*!
 * `@nextcloud/axios` as the global script's own compilation sees it.
 *
 * The global script (openregister-integration-global.js) runs on every
 * Nextcloud page, and nothing in its boot code sends a request: only the tabs
 * and cards it registers do, and those are lazy chunks. Importing the
 * axiosDefaults module from the entry put axios in the every-page script
 * (~80 KB minified). webpack.config.js aliases `@nextcloud/axios` to this
 * file in the global compilation only, so the client is configured the moment
 * the first lazy chunk that uses it is evaluated, before it can send anything,
 * and axios travels in the lazy vendor chunk instead of the entry.
 *
 * @spec openspec/specs/frontend-store-client-state/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import axios from '@nextcloud/axios-actual'
import { withoutXsrfCookieRead } from '../services/xsrfCookieRead.js'

export * from '@nextcloud/axios-actual'
export default withoutXsrfCookieRead(axios)
