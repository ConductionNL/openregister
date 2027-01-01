/**
 * The reports store memoises widget data per data source, and a forced refresh refetches.
 *
 * @spec openspec/specs/frontend-store-client-state/spec.md#scenario-force-refresh-bypasses-the-cache
 */
import { createPinia, setActivePinia } from 'pinia'
import { useReportsStore } from './reports.js'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn(), put: jest.fn(), delete: jest.fn() },
}))
jest.mock('@nextcloud/router', () => ({
	__esModule: true,
	generateUrl: jest.fn((path) => '/index.php' + path),
}))

const SOURCE = { mode: 'aggregation', register: 'r', schema: 's', name: 'byStatus' }

describe('reports widget memo', () => {
	let store
	let fetches

	beforeEach(() => {
		setActivePinia(createPinia())
		store = useReportsStore()
		fetches = 0
		store._fetchWidgetSource = jest.fn(async () => {
			fetches++
			return { answer: fetches }
		})
	})

	/**
	 * @spec openspec/specs/frontend-store-client-state/spec.md#scenario-force-refresh-bypasses-the-cache
	 */
	it('a forced refresh fetches again and overwrites the memoised entry', async () => {
		const first = await store.fetchWidgetData({ dataSource: SOURCE })
		const memo = await store.fetchWidgetData({ dataSource: SOURCE })
		const forced = await store.fetchWidgetData({ dataSource: SOURCE }, true)

		expect(first).toEqual({ answer: 1 })
		expect(memo).toEqual({ answer: 1 })
		expect(forced).toEqual({ answer: 2 })
		expect(store._fetchWidgetSource).toHaveBeenCalledTimes(2)
		expect(Object.values(store.widgetData).map((entry) => entry.data)).toEqual([{ answer: 2 }])
	})
})
