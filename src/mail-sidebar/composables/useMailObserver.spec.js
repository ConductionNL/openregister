/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Parsing the Mail app URL and following it as the user navigates.
 *
 * @spec exclude Unit test of the client-side mail URL observer.
 */

import axios from '@nextcloud/axios'
import { flushPromises, mount } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import {
	parseMailUrl,
	resetMailboxAccounts,
	resolveAccountId,
	useMailObserver,
} from './useMailObserver.js'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn() },
}))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (path, params = {}) =>
		path.replace(/{(\w+)}/g, (m, key) => params[key]),
}))

// Mail as the API answers it: account 1 holds mailboxes 2 and 7, account 5
// holds mailboxes 3 and 8; message 42 sits in mailbox 3, message 6 in mailbox 7.
const MAIL_MAILBOXES = { 1: [2, 7], 5: [3, 8] }
const MAIL_MESSAGE_BOXES = { 6: 7, 42: 3 }

/**
 * Answer axios.get the way Mail's API would for the fixture above.
 *
 * @param {string} url The requested URL
 * @param {object} config The axios config
 * @return {Promise<object>} The response
 */
function mailApi(url, config = {}) {
	if (url === '/apps/mail/api/accounts') {
		return Promise.resolve({
			data: Object.keys(MAIL_MAILBOXES).map((id) => ({
				id: +id,
				accountId: +id,
			})),
		})
	}
	if (url === '/apps/mail/api/mailboxes') {
		const accountId = config.params.accountId
		return Promise.resolve({
			data: {
				id: accountId,
				mailboxes: MAIL_MAILBOXES[accountId].map((databaseId) => ({
					databaseId,
					accountId,
				})),
			},
		})
	}
	const message = url.match(/^\/apps\/mail\/api\/messages\/(\d+)$/)
	if (message) {
		return Promise.resolve({
			data: {
				databaseId: +message[1],
				mailboxId: MAIL_MESSAGE_BOXES[message[1]],
			},
		})
	}
	return Promise.reject(new Error(`unexpected ${url}`))
}

beforeEach(() => {
	resetMailboxAccounts()
	axios.get.mockReset()
	axios.get.mockImplementation(mailApi)
})

describe('parseMailUrl', () => {
	it.each([
		['/apps/mail/box/priority/thread/6', null, null, 6],
		['/apps/mail/box/2/thread/42', null, 2, 42],
		['/apps/mail/box/starred/2/thread/42', null, 2, 42],
		['/apps/mail/box/3', null, 3, null],
		['#/accounts/4/folders/INBOX/messages/9', 4, null, 9],
		['#/accounts/5/folders/INBOX/', 5, null, null],
		['/apps/files/', null, null, null],
		['', null, null, null],
		[null, null, null, null],
	])(
		'reads %s as account %s, mailbox %s, message %s',
		(url, accountId, mailboxId, messageId) => {
			expect(parseMailUrl(url)).toEqual({
				accountId,
				mailboxId,
				messageId,
				sender: null,
			})
		},
	)
})

describe('resolveAccountId', () => {
	it("finds the account through the message's mailbox, not the URL's box", async () => {
		await expect(
			resolveAccountId({ mailboxId: 2, messageId: 42 }),
		).resolves.toBe(5)
	})

	it('finds the account of a unified-box message', async () => {
		await expect(
			resolveAccountId({ mailboxId: null, messageId: 6 }),
		).resolves.toBe(1)
	})

	it('finds the account of a mailbox without an open message', async () => {
		await expect(
			resolveAccountId({ mailboxId: 8, messageId: null }),
		).resolves.toBe(5)
		expect(axios.get).not.toHaveBeenCalledWith(
			expect.stringMatching(/messages/),
			expect.anything(),
		)
	})

	it('reads the mailbox list once while it knows the mailbox', async () => {
		await resolveAccountId({ mailboxId: 3, messageId: null })
		await resolveAccountId({ mailboxId: 7, messageId: null })
		expect(
			axios.get.mock.calls.filter(
				([url]) => url === '/apps/mail/api/accounts',
			),
		).toHaveLength(1)
	})

	it('answers null for a mailbox Mail does not know', async () => {
		await expect(
			resolveAccountId({ mailboxId: 99, messageId: null }),
		).resolves.toBeNull()
	})
})

/**
 * Mount a component that uses the observer.
 *
 * @param {object} options The observer options
 * @return {{wrapper: object, state: object}} The wrapper and observer state
 */
function observe(options) {
	let state
	const Host = defineComponent({
		setup() {
			state = useMailObserver(options)
			return () => h('div')
		},
	})
	const wrapper = mount(Host)
	return { wrapper, state }
}

describe('useMailObserver', () => {
	beforeEach(() => {
		jest.useFakeTimers()
		window.history.replaceState(null, '', '/apps/mail/box/2/thread/42')
	})
	afterEach(() => {
		jest.useRealTimers()
		window.history.replaceState(null, '', '/')
	})

	it('parses the URL on mount and takes the account from Mail', async () => {
		const { state } = observe()
		await flushPromises()
		expect(state.accountId.value).toBe(5)
		expect(state.messageId.value).toBe(42)
		expect(state.isMessageView.value).toBe(true)
	})

	it('publishes the message only together with its account', async () => {
		let answer
		axios.get.mockImplementation((url, config) =>
			url === '/apps/mail/api/messages/42'
				? new Promise((resolve) => {
						answer = resolve
					})
				: mailApi(url, config),
		)
		const { state } = observe()
		await flushPromises()
		expect(state.messageId.value).toBeNull()
		answer({ data: { databaseId: 42, mailboxId: 3 } })
		await flushPromises()
		expect(state.accountId.value).toBe(5)
		expect(state.messageId.value).toBe(42)
	})

	it('leaves the account empty when Mail cannot be asked', async () => {
		axios.get.mockRejectedValue(new Error('offline'))
		const { state } = observe()
		await flushPromises()
		expect(state.accountId.value).toBeNull()
		expect(state.messageId.value).toBe(42)
	})

	it('drops a resolution that a later navigation overtook', async () => {
		const answers = {}
		axios.get.mockImplementation((url, config) => {
			const message = url.match(/messages\/(\d+)$/)
			return message
				? new Promise((resolve) => {
						answers[message[1]] = resolve
					})
				: mailApi(url, config)
		})
		const onChange = jest.fn()
		const { state } = observe({ onChange })
		window.history.pushState(null, '', '/apps/mail/box/7/thread/6')
		window.dispatchEvent(new Event('popstate'))
		jest.advanceTimersByTime(300)
		answers[6]({ data: { databaseId: 6, mailboxId: 7 } })
		await flushPromises()
		answers[42]({ data: { databaseId: 42, mailboxId: 3 } })
		await flushPromises()
		expect(state.accountId.value).toBe(1)
		expect(state.messageId.value).toBe(6)
		expect(onChange).toHaveBeenCalledTimes(1)
	})

	it.each([
		['#/accounts/1/folders/INBOX/messages/42', 1, 42],
		['#/accounts/2/folders/Archief/messages/108', 2, 108],
	])(
		'reads %s as account %s, message %s and calls back once, 300 ms after the last change',
		async (hash, accountId, messageId) => {
			const onChange = jest.fn()
			observe({ onChange })
			await flushPromises()
			window.history.pushState(null, '', '/apps/mail/' + hash)
			window.dispatchEvent(new HashChangeEvent('hashchange'))
			jest.advanceTimersByTime(299)
			await flushPromises()
			expect(onChange).not.toHaveBeenCalled()
			jest.advanceTimersByTime(1)
			await flushPromises()
			expect(onChange).toHaveBeenCalledTimes(1)
			expect(onChange.mock.calls[0][0]).toMatchObject({ accountId, messageId })
		},
	)

	it('sees a pushState change on the 500 ms poll and calls back once after the default 300 ms', async () => {
		const onChange = jest.fn()
		const { state } = observe({ onChange })
		await flushPromises()
		window.history.pushState(null, '', '/apps/mail/box/7/thread/6')
		jest.advanceTimersByTime(499)
		await flushPromises()
		jest.advanceTimersByTime(300)
		await flushPromises()
		expect(onChange).not.toHaveBeenCalled()
		jest.advanceTimersByTime(1)
		await flushPromises()
		expect(onChange).toHaveBeenCalledTimes(1)
		expect(state.messageId.value).toBe(6)
		expect(state.accountId.value).toBe(1)
		jest.advanceTimersByTime(5000)
		await flushPromises()
		expect(onChange).toHaveBeenCalledTimes(1)
	})

	it('picks up a pushState navigation on the next poll, debounced', async () => {
		const onChange = jest.fn()
		const { state } = observe({ onChange, debounceMs: 100 })
		await flushPromises()
		window.history.pushState(null, '', '/apps/mail/box/7')
		jest.advanceTimersByTime(500)
		await flushPromises()
		expect(onChange).not.toHaveBeenCalled()
		jest.advanceTimersByTime(100)
		await flushPromises()
		expect(onChange).toHaveBeenCalledWith({
			accountId: 1,
			mailboxId: 7,
			messageId: null,
			sender: null,
		})
		expect(state.accountId.value).toBe(1)
		expect(state.isMessageView.value).toBe(false)
	})

	it('prefers the hash over the path and reacts to hashchange', async () => {
		const onChange = jest.fn()
		const { state } = observe({ onChange })
		await flushPromises()
		window.history.replaceState(
			null,
			'',
			'/x#/accounts/3/folders/INBOX/messages/8',
		)
		window.dispatchEvent(new Event('hashchange'))
		jest.advanceTimersByTime(300)
		await flushPromises()
		expect(state.accountId.value).toBe(3)
		expect(state.messageId.value).toBe(8)
		expect(onChange).toHaveBeenCalledTimes(1)
	})

	it('does not call back when the URL changes but the ids do not', async () => {
		const onChange = jest.fn()
		observe({ onChange })
		await flushPromises()
		window.history.pushState(null, '', '/apps/mail/box/starred/thread/42')
		window.dispatchEvent(new Event('popstate'))
		jest.advanceTimersByTime(300)
		await flushPromises()
		expect(onChange).not.toHaveBeenCalled()
	})

	it('restarts the debounce when the URL changes again', async () => {
		const onChange = jest.fn()
		observe({ onChange })
		await flushPromises()
		window.history.pushState(null, '', '/apps/mail/box/7')
		window.dispatchEvent(new Event('popstate'))
		jest.advanceTimersByTime(200)
		window.history.pushState(null, '', '/apps/mail/box/8')
		window.dispatchEvent(new Event('popstate'))
		jest.advanceTimersByTime(300)
		await flushPromises()
		expect(onChange).toHaveBeenCalledTimes(1)
		expect(onChange).toHaveBeenCalledWith(
			expect.objectContaining({ accountId: 5, mailboxId: 8 }),
		)
	})

	it('stops listening and polling once unmounted', async () => {
		const onChange = jest.fn()
		const { wrapper } = observe({ onChange })
		window.history.pushState(null, '', '/apps/mail/box/7')
		window.dispatchEvent(new Event('popstate'))
		wrapper.unmount()
		jest.advanceTimersByTime(2000)
		window.dispatchEvent(new Event('popstate'))
		jest.advanceTimersByTime(2000)
		await flushPromises()
		expect(onChange).not.toHaveBeenCalled()
	})
})
