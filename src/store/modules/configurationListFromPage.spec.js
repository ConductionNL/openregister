/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/configurations-list-from-the-page/tasks.md#task-2.1
 */
import { loadState } from '@nextcloud/initial-state'
import { createPinia, setActivePinia } from 'pinia'
import { resetConfigurationListFromPage, takeConfigurationListFromPage, useConfigurationStore } from './configuration.js'

jest.mock('@nextcloud/initial-state', () => ({ loadState: jest.fn() }))

const listing = [{ id: 1, title: 'One', registers: [3] }]

/**
 * A fetch answering the configurations listing.
 *
 * @param {Array<object>} results The listing.
 * @return {jest.Mock} The fetch.
 */
function answering(results) {
	return jest.fn(async () => ({ ok: true, json: async () => ({ results }) }))
}

beforeEach(() => {
	setActivePinia(createPinia())
	resetConfigurationListFromPage()
	loadState.mockReset()
	global.fetch = answering([{ id: 2, title: 'Fresh' }])
})

afterEach(() => {
	delete global.fetch
})

describe('the configuration list the page carries', () => {
	it('is taken once: the first load uses it without a read, the next one reads', async () => {
		loadState.mockReturnValue({ results: listing })
		const store = useConfigurationStore()

		const first = await store.loadConfigurationList()
		expect(global.fetch).not.toHaveBeenCalled()
		expect(first).toEqual({ response: null, data: listing })
		expect(store.configurationList.map((c) => c.id)).toEqual([1])

		await store.loadConfigurationList()
		expect(global.fetch).toHaveBeenCalledTimes(1)
		expect(store.configurationList.map((c) => c.id)).toEqual([2])
	})

	it('is read from the endpoint when the page carries none or a malformed one', async () => {
		loadState.mockReturnValue({ items: [] })
		const store = useConfigurationStore()

		await store.loadConfigurationList()

		expect(global.fetch).toHaveBeenCalledWith('/index.php/apps/openregister/api/v1/configurations', { method: 'GET' })
		expect(store.configurationList.map((c) => c.id)).toEqual([2])
	})

	it('is never used after a refresh, so a write never brings back the older copy', async () => {
		loadState.mockReturnValue({ results: listing })
		const store = useConfigurationStore()

		await store.refreshConfigurationList()
		await store.loadConfigurationList()

		expect(global.fetch).toHaveBeenCalledTimes(2)
		expect(store.configurationList.map((c) => c.id)).toEqual([2])
	})

	it('answers null when the initial state cannot be read', () => {
		loadState.mockImplementation(() => {
			throw new Error('no state')
		})

		expect(takeConfigurationListFromPage()).toBeNull()
		expect(takeConfigurationListFromPage()).toBeNull()
	})
})
