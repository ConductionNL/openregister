/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Web Push client (js/openregister-push-client.js): opt-in subscribe on a
 * gesture, POST of the subscription, DELETE on disable.
 *
 * @spec openspec/specs/web-push-delivery/spec.md#scenario-user-opts-in-via-the-toggle
 */

const CLIENT = '../../js/openregister-push-client.js'

/**
 * Load the client script fresh, with a browser that supports push.
 *
 * @param {object} overrides Test doubles for the subscription flow.
 * @return {object} The doubles and the exposed client.
 */
function loadClient(overrides = {}) {
	const subscription = {
		endpoint: 'https://push.example/abc',
		toJSON: () => ({ endpoint: 'https://push.example/abc', keys: { p256dh: 'k', auth: 'a' } }),
		unsubscribe: jest.fn(() => Promise.resolve(true)),
	}
	const registration = {
		pushManager: {
			subscribe: jest.fn(() => Promise.resolve(subscription)),
			getSubscription: jest.fn(() => Promise.resolve(overrides.existing ?? null)),
		},
	}
	const fetchMock = jest.fn((url) => Promise.resolve({
		json: () => Promise.resolve({ configured: true, publicKey: 'AQAB' }),
		url,
	}))
	global.fetch = fetchMock
	global.OC = {
		filePath: () => '/apps/openregister/js/openregister-push-sw.js',
		generateUrl: (path) => '/index.php' + path,
		requestToken: 'token',
	}
	Object.defineProperty(navigator, 'serviceWorker', {
		configurable: true,
		value: {
			register: jest.fn(() => Promise.resolve(registration)),
			getRegistration: jest.fn(() => Promise.resolve(overrides.existing ? registration : undefined)),
		},
	})
	window.PushManager = function PushManager() {}
	const requestPermission = jest.fn(() => Promise.resolve(overrides.permission ?? 'granted'))
	window.Notification = function Notification() {}
	window.Notification.requestPermission = requestPermission
	window.Notification.permission = 'default'
	window.OCA = undefined
	jest.isolateModules(() => {
		require(CLIENT)
	})
	return { client: window.OCA.OpenRegister.WebPush, fetchMock, registration, subscription, requestPermission }
}

describe('Web Push client', () => {
	it('asks for permission only when enablePush is called, not on load', () => {
		const { requestPermission, registration, fetchMock } = loadClient()

		expect(requestPermission).not.toHaveBeenCalled()
		expect(registration.pushManager.subscribe).not.toHaveBeenCalled()
		expect(fetchMock).not.toHaveBeenCalled()
	})

	it('subscribes and POSTs the subscription when the user enables push', async () => {
		const { client, fetchMock, registration, requestPermission } = loadClient()

		await expect(client.enablePush()).resolves.toBe(true)

		expect(requestPermission).toHaveBeenCalledTimes(1)
		expect(registration.pushManager.subscribe).toHaveBeenCalledWith(
			expect.objectContaining({ userVisibleOnly: true }),
		)
		const post = fetchMock.mock.calls.find(([, init]) => init?.method === 'POST')
		expect(post[0]).toBe('/index.php/apps/openregister/webpush/subscription')
		expect(JSON.parse(post[1].body)).toEqual({
			endpoint: 'https://push.example/abc',
			keys: { p256dh: 'k', auth: 'a' },
		})
	})

	it('subscribes nothing when the permission is not granted', async () => {
		const { client, fetchMock, registration } = loadClient({ permission: 'denied' })

		await expect(client.enablePush()).rejects.toThrow('Notification permission not granted')

		expect(registration.pushManager.subscribe).not.toHaveBeenCalled()
		expect(fetchMock.mock.calls.find(([, init]) => init?.method === 'POST')).toBeUndefined()
	})

	it('unsubscribes and DELETEs the subscription when the user disables push', async () => {
		const existing = {
			endpoint: 'https://push.example/abc',
			unsubscribe: jest.fn(() => Promise.resolve(true)),
		}
		const { client, fetchMock, registration } = loadClient({ existing })
		registration.pushManager.getSubscription.mockResolvedValue(existing)

		await expect(client.disablePush()).resolves.toBe(true)

		expect(existing.unsubscribe).toHaveBeenCalledTimes(1)
		const del = fetchMock.mock.calls.find(([, init]) => init?.method === 'DELETE')
		expect(del[0]).toBe('/index.php/apps/openregister/webpush/subscription')
		expect(JSON.parse(del[1].body)).toEqual({ endpoint: 'https://push.example/abc' })
	})

	it('swallows the stock popup of an OpenRegister notification once push is on, and only that one', async () => {
		const { client } = loadClient()
		const Native = window.Notification
		const shown = []
		const Recording = function(title, options) {
			shown.push([title, options])
		}
		Recording.requestPermission = Native.requestPermission
		Recording.permission = 'granted'
		window.Notification = Recording
		jest.isolateModules(() => {
			require(CLIENT)
		})
		const fresh = window.OCA.OpenRegister.WebPush
		await fresh.enablePush()

		// eslint-disable-next-line no-new
		new window.Notification('Own', { icon: '/apps/openregister/webpush/icon' })
		// eslint-disable-next-line no-new
		new window.Notification('Other app', { icon: '/apps/files/icon' })

		expect(client).toBeDefined()
		expect(shown).toEqual([['Other app', { icon: '/apps/files/icon' }]])
	})
})
