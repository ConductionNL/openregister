/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The two paginator handlers of a store-paged list: each asks the store for
 * the page, then clears the selection; a failure keeps the selection.
 *
 * @spec exclude Unit test of client-side list pagination handlers.
 */

import { storePaging } from './storePaging.js'

/**
 * @param {object} options storePaging options
 * @return {object} A fake component with the mixin methods and a selection
 */
function list(options) {
	const vm = { selected: ['a', 'b'] }
	const { methods } = storePaging({ selection: 'selected', ...options })
	Object.entries(methods).forEach(([name, fn]) => {
		vm[name] = fn.bind(vm)
	})
	return vm
}

describe('storePaging', () => {
	let errorSpy

	beforeEach(() => {
		errorSpy = jest.spyOn(console, 'error').mockImplementation(() => {})
	})

	afterEach(() => {
		errorSpy.mockRestore()
	})

	it('fetches the page at the store page size and clears the selection', async () => {
		const fetch = jest.fn().mockResolvedValue()
		const vm = list({ fetch, limit: () => 25 })

		await vm.onPageChanged(3)

		expect(fetch).toHaveBeenCalledWith({ page: 3, limit: 25 })
		expect(vm.selected).toEqual([])
	})

	it('keeps the selection and logs when the page cannot be fetched', async () => {
		const failure = new Error('boom')
		const vm = list({
			fetch: jest.fn().mockRejectedValue(failure),
			limit: () => 25,
		})

		await vm.onPageChanged(2)

		expect(vm.selected).toEqual(['a', 'b'])
		expect(errorSpy).toHaveBeenCalledWith('Error loading page:', failure)
	})

	it('stays quiet about a failed page change when logging is off', async () => {
		const vm = list({
			fetch: jest.fn().mockRejectedValue(new Error('boom')),
			limit: () => 25,
			logPageError: false,
		})

		await vm.onPageChanged(2)

		expect(errorSpy).not.toHaveBeenCalled()
		expect(vm.selected).toEqual(['a', 'b'])
	})

	it('goes back to page 1 at the new size and clears the selection', async () => {
		const fetch = jest.fn().mockResolvedValue()
		const vm = list({ fetch, limit: () => 25 })

		await vm.onPageSizeChanged(100)

		expect(fetch).toHaveBeenCalledWith({ page: 1, limit: 100 })
		expect(vm.selected).toEqual([])
	})

	it('keeps the selection and logs when the new size cannot be fetched', async () => {
		const failure = new Error('boom')
		const vm = list({
			fetch: jest.fn().mockRejectedValue(failure),
			limit: () => 25,
			logPageError: false,
		})

		await vm.onPageSizeChanged(50)

		expect(vm.selected).toEqual(['a', 'b'])
		expect(errorSpy).toHaveBeenCalledWith('Error changing page size:', failure)
	})
})
