/*!
 * Characterisation of the EditWebhook form defaults: their exact shape and key order, and that each call is fresh.
 *
 * @spec exclude Client-side form defaults.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import {
	defaultWebhookConfiguration,
	defaultWebhookItem,
} from './webhookDefaults.js'

jest.mock('@nextcloud/l10n', () => ({ t: (app, text) => text }))

describe('defaultWebhookItem', () => {
	it('starts a new webhook with these fields, in this order', () => {
		expect(JSON.stringify(defaultWebhookItem())).toBe(
			JSON.stringify({
				name: '',
				url: '',
				method: 'POST',
				enabled: true,
				events: [],
				maxRetries: 3,
				timeout: 30,
				retryPolicy: 'exponential',
				secret: null,
				headers: {},
				filters: {},
				configuration: defaultWebhookConfiguration(),
			}),
		)
	})

	it('gives every form its own objects', () => {
		const first = defaultWebhookItem()
		const second = defaultWebhookItem()
		first.events.push('created')
		first.headers.X = '1'
		first.configuration.responseMapping.a = 'b'
		expect(second.events).toEqual([])
		expect(second.headers).toEqual({})
		expect(second.configuration.responseMapping).toEqual({})
	})
})
