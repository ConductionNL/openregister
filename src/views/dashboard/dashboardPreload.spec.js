/*!
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { getWidgetTypeEntry, loadLazyComponent } from '@conduction/nextcloud-vue'
import { loadDashboardView, preloadDashboardWidgets } from './dashboardPreload.js'

jest.mock('@conduction/nextcloud-vue', () => ({
	__esModule: true,
	getWidgetTypeEntry: jest.fn(),
	loadLazyComponent: jest.fn(() => Promise.resolve(null)),
}))

jest.mock('./DashboardIndex.vue', () => ({
	__esModule: true,
	default: { name: 'DashboardIndex' },
}))

const tasksRenderer = { name: 'LazyCnTasksWidget' }

describe('dashboard widget preload', () => {
	beforeEach(() => {
		getWidgetTypeEntry.mockReset()
		loadLazyComponent.mockClear()
		getWidgetTypeEntry.mockImplementation((type) =>
			type === 'tasks' ? { renderer: tasksRenderer } : null,
		)
	})

	it('starts the renderer of every library widget the Dashboard shows, once per type', () => {
		const started = preloadDashboardWidgets([
			{ id: 'a', type: 'custom' },
			{ id: 'b', type: 'tasks' },
			{ id: 'c', type: 'tasks' },
		])

		expect(started).toEqual(['tasks'])
		expect(loadLazyComponent).toHaveBeenCalledTimes(1)
		expect(loadLazyComponent).toHaveBeenCalledWith(tasksRenderer)
		expect(getWidgetTypeEntry).not.toHaveBeenCalledWith('custom')
	})

	it('skips types the registry does not know, entries without a renderer and malformed widgets', () => {
		getWidgetTypeEntry.mockImplementation((type) =>
			type === 'bare' ? {} : null,
		)

		expect(
			preloadDashboardWidgets([
				null,
				{},
				{ type: 'unknown' },
				{ type: 'bare' },
			]),
		).toEqual([])
		expect(loadLazyComponent).not.toHaveBeenCalled()
	})

	it("defaults to the Dashboard's own widgets: the tasks inbox is its one library widget", () => {
		expect(preloadDashboardWidgets()).toEqual(['tasks'])
		expect(loadLazyComponent).toHaveBeenCalledWith(tasksRenderer)
	})

	it('loads the view with its widget chunks started first', async () => {
		const view = await loadDashboardView()

		expect(view.default.name).toBe('DashboardIndex')
		expect(loadLazyComponent).toHaveBeenCalledWith(tasksRenderer)
	})
})
