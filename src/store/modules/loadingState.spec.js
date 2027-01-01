/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The loading and error state around a store request.
 *
 * @spec exclude Unit test of client-side loading and error state.
 */

import { failureText, whileLoading } from './loadingState.js'

describe('failureText', () => {
	it('prefers the server error, then the failure message, then the fallback', () => {
		expect(
			failureText(
				{ response: { data: { error: 'Server' } }, message: 'M' },
				'F',
			),
		).toBe('Server')
		expect(failureText({ message: 'M' }, 'F')).toBe('M')
		expect(failureText({}, 'F')).toBe('F')
	})
})

describe('whileLoading', () => {
	it('raises loading during the request, clears the error and returns the result', async () => {
		const store = { loading: false, error: 'old' }
		let during
		const run = jest.fn(async () => {
			during = { loading: store.loading, error: store.error }
			return { ok: true }
		})

		const result = await whileLoading(store, {
			run,
			failure: 'f',
			log: jest.fn(),
		})

		expect(result).toEqual({ ok: true })
		expect(during).toEqual({ loading: true, error: null })
		expect(store.loading).toBe(false)
		expect(store.error).toBeNull()
	})

	it('stores and logs a failure, rethrows it and still lowers loading', async () => {
		const store = { loading: false, error: null }
		const failure = { response: { data: { error: 'Nope' } } }
		const log = jest.fn()

		await expect(
			whileLoading(store, {
				run: () => Promise.reject(failure),
				failure: 'fallback',
				log,
			}),
		).rejects.toBe(failure)

		expect(store.error).toBe('Nope')
		expect(log).toHaveBeenCalledWith(failure)
		expect(store.loading).toBe(false)
	})

	it('words a failure that names nothing with the fallback', async () => {
		const store = { loading: false, error: null }

		await expect(
			whileLoading(store, {
				run: () => Promise.reject({}),
				failure: 'Could not load',
				log: jest.fn(),
			}),
		).rejects.toEqual({})

		expect(store.error).toBe('Could not load')
	})
})
