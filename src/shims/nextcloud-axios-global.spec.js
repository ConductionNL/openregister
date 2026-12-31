/*!
 * The global script's `@nextcloud/axios` shim hands out the real shared client
 * with the XSRF cookie read already off, so the global script's lazy tabs and
 * cards send at once without the entry importing axios.
 *
 * @spec openspec/specs/frontend-store-client-state/spec.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

jest.mock('@nextcloud/axios-actual', () => jest.requireActual('@nextcloud/axios'), {
	virtual: true,
})

describe('nextcloud-axios-global shim', () => {
	it('is the shared @nextcloud/axios client', () => {
		const shim = require('./nextcloud-axios-global.js').default
		expect(shim).toBe(jest.requireActual('@nextcloud/axios').default)
	})

	it('has the XSRF cookie read turned off before any caller gets it', () => {
		const shim = require('./nextcloud-axios-global.js').default
		expect(shim.defaults.withXSRFToken).toBe(false)
	})
})
