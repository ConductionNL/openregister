/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/mdm-frontend/spec.md
 */

import { qualitySelection } from './qualitySelection.js'

const mockStore = {
	hasSelection: false,
	isLoading: false,
	selectedRegister: null,
	selectedSchema: null,
}
jest.mock('../../store/store.js', () => ({
	get qualityStore() {
		return mockStore
	},
}))

/**
 * Build a page that carries the mixin, with a recording loadData and a
 * $watch that keeps the registered callback.
 *
 * @return {object} the page
 */
function page() {
	const watchers = []
	const p = {
		loadData: jest.fn(),
		$watch: (source, cb) => watchers.push({ source, cb }),
		watchers,
		...qualitySelection.methods,
	}
	p.hasSelection = qualitySelection.computed.hasSelection.call(p)
	return p
}

describe('qualitySelection mixin', () => {
	beforeEach(() => {
		mockStore.hasSelection = false
		mockStore.isLoading = false
	})

	it('proxies the store selection and loading flags', () => {
		mockStore.hasSelection = true
		mockStore.isLoading = true
		expect(qualitySelection.computed.hasSelection()).toBe(true)
		expect(qualitySelection.computed.loading()).toBe(true)
	})

	it('loads on mount only when a selection exists', () => {
		const without = page()
		qualitySelection.mounted.call(without)
		expect(without.loadData).not.toHaveBeenCalled()

		mockStore.hasSelection = true
		const withSel = page()
		qualitySelection.mounted.call(withSel)
		expect(withSel.loadData).toHaveBeenCalledTimes(1)
	})

	it('reloads when the register or schema selection changes', () => {
		const p = page()
		qualitySelection.mounted.call(p)
		expect(p.watchers).toHaveLength(1)
		mockStore.selectedRegister = '1'
		mockStore.selectedSchema = '2'
		expect(p.watchers[0].source()).toEqual(['1', '2'])
		p.watchers[0].cb()
		expect(p.loadData).toHaveBeenCalledTimes(1)
	})
})
