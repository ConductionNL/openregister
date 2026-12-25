/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Previous and next over a list read by offset.
 *
 * @spec exclude Unit test of client-side paging.
 */

import { offsetPaging } from './offsetPaging.js'

/**
 * @param {object} state The page's offset, limit and total
 * @param {string} [load] The load method name
 * @return {object} A fake page with the mixin methods
 */
function page(state, load) {
	const vm = { ...state, reload: jest.fn() }
	const { methods } = offsetPaging('total', load)
	Object.entries(methods).forEach(([name, fn]) => {
		vm[name] = fn.bind(vm)
	})
	return vm
}

describe('offsetPaging', () => {
	it('moves forward by one page and reads it', () => {
		const vm = page({ offset: 0, limit: 20, total: 50 }, 'reload')

		vm.nextPage()

		expect(vm.offset).toBe(20)
		expect(vm.reload).toHaveBeenCalledTimes(1)
	})

	it('does not move past the last page', () => {
		const vm = page({ offset: 40, limit: 20, total: 50 }, 'reload')

		vm.nextPage()

		expect(vm.offset).toBe(40)
		expect(vm.reload).not.toHaveBeenCalled()
	})

	it('does not step to an empty page when the total is an exact multiple', () => {
		const vm = page({ offset: 20, limit: 20, total: 40 }, 'reload')

		vm.nextPage()

		expect(vm.offset).toBe(20)
	})

	it('moves back by one page and never below zero', () => {
		const vm = page({ offset: 30, limit: 20, total: 90 }, 'reload')

		vm.previousPage()
		expect(vm.offset).toBe(10)

		vm.previousPage()
		expect(vm.offset).toBe(0)
		expect(vm.reload).toHaveBeenCalledTimes(2)

		vm.previousPage()
		expect(vm.reload).toHaveBeenCalledTimes(2)
	})

	it('only moves the offset when the page names no load method', () => {
		const vm = page({ offset: 0, limit: 10, total: 30 })

		vm.nextPage()

		expect(vm.offset).toBe(10)
		expect(vm.reload).not.toHaveBeenCalled()
	})
})
