/**
 * AvgIndex — the view defaults, the tab list and the case filters.
 *
 * Like AvgIndex.spec.js this exercises the options object (computed getters,
 * watchers and methods) against a synthetic `this`, with the AVG store mocked.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

// Mock the store singleton the component imports so we can assert dispatches.
// The object is created inside the (hoisted) factory to avoid a TDZ, then
// referenced in the tests via the mocked module export.
import AvgIndex from './AvgIndex.vue'
import { avgStore as mockStore } from '../../store/store.js'

jest.mock('../../store/store.js', () => ({
	__esModule: true,
	avgStore: {},
}))
jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn(), post: jest.fn(), put: jest.fn() },
}))
jest.mock('@nextcloud/router', () => ({
	__esModule: true,
	generateUrl: jest.fn((p) => p),
}))
// Stub @nextcloud/vue wholesale — we exercise the options object, not the
// rendered DOM, so the heavy real component chain (auth/logger/storage) is
// unnecessary and otherwise breaks under jsdom.
jest.mock(
	'@nextcloud/vue',
	() =>
		new Proxy(
			{ __esModule: true },
			{
				get: (target, prop) =>
					prop in target
						? target[prop]
						: { name: String(prop), render: () => null },
			},
		),
)
// Stub each imported icon so the rendered markup stays independent of the
// icon library.
jest.mock(
	'vue-material-design-icons/AccountCheckOutline.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/AccountSearch.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/AlertCircleOutline.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/AlertOutline.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/Archive.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/ArrowLeft.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/BankOutline.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/CheckCircleOutline.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/CheckboxMarkedCircleOutline.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/ClipboardTextClockOutline.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/ClockOutline.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/DatabaseSearchOutline.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/Download.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/EyeOutline.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/FileDocumentEditOutline.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/FileDocumentOutline.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/Magnify.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/MagnifyClose.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/Marker.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/OpenInNew.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/Pencil.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/Plus.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/Refresh.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/ShieldAlertOutline.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/ShieldLockOutline.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)
jest.mock(
	'vue-material-design-icons/TrashCanOutline.vue',
	() => ({ __esModule: true, default: { name: 'icon', render: () => null } }),
)

const computedCall = (key, ctx) => AvgIndex.computed[key].call(ctx)
const methodCall = (key, ctx, ...args) => AvgIndex.methods[key].call(ctx, ...args)

describe('AvgIndex — defaults and tabs', () => {
	it('opens on the activities tab with no case selected, no filters and no drafts', () => {
		expect(AvgIndex.data()).toEqual({
			activeTab: 'activities',
			dialogOpen: false,
			dialogActivity: null,
			dsar: { subject: '', type: '' },
			selectedCaseId: null,
			caseFilters: { status: null, handler: null, overdue: false },
			regulatorReferenceDraft: '',
			extensionReasonDraft: '',
			denialDialogOpen: false,
			redactionDialogOpen: false,
			identityResult: null,
			escalateResult: null,
		})
	})

	it('gives every tab its label and icon', () => {
		expect(computedCall('tabs', {})).toEqual([
			{ id: 'activities', label: 'Activities', icon: 'ShieldLockOutline' },
			{ id: 'accountability', label: 'Accountability', icon: 'FileDocumentOutline' },
			{ id: 'dsar', label: 'DSAR', icon: 'AccountSearch' },
			{ id: 'cases', label: 'Cases', icon: 'ClipboardTextClockOutline' },
			{ id: 'compliance', label: 'Compliance', icon: 'ShieldAlertOutline' },
		])
	})
})

describe('AvgIndex — case filters and refresh', () => {
	const cases = [
		{ uuid: 'a', status: 'received', handler: 'ann', isOverdue: true },
		{ uuid: 'b', status: 'received', handler: 'bob', isOverdue: false },
		{ uuid: 'c', status: 'closed', handler: 'ann' },
	]

	it('keeps every case when no filter is set', () => {
		expect(computedCall('filteredCases', { cases, caseFilters: {} })).toHaveLength(3)
	})

	it('combines the status, handler and overdue filters', () => {
		const ids = (caseFilters) => computedCall('filteredCases', { cases, caseFilters }).map((c) => c.uuid)
		expect(ids({ status: 'received' })).toEqual(['a', 'b'])
		expect(ids({ handler: 'ann' })).toEqual(['a', 'c'])
		expect(ids({ status: 'received', handler: 'bob' })).toEqual(['b'])
		expect(ids({ handler: 'ann', overdue: true })).toEqual(['a'])
		expect(ids({ status: 'closed', overdue: true })).toEqual([])
	})

	it('reads the case lifecycle once, only when the store has none yet', async () => {
		mockStore.fetchCases = jest.fn().mockResolvedValue([])
		mockStore.fetchActivePolicyPack = jest.fn().mockResolvedValue(null)
		mockStore.fetchCaseLifecycle = jest.fn()
		mockStore.caseLifecycle = null
		await methodCall('refreshCases', { caseFilters: {}, activePolicyPack: {} })
		expect(mockStore.fetchCaseLifecycle).toHaveBeenCalledTimes(1)

		mockStore.caseLifecycle = { states: [] }
		await methodCall('refreshCases', { caseFilters: {}, activePolicyPack: {} })
		expect(mockStore.fetchCaseLifecycle).toHaveBeenCalledTimes(1)
	})

	it('does not need a store that cannot read the lifecycle', async () => {
		mockStore.caseLifecycle = null
		delete mockStore.fetchCaseLifecycle
		await expect(methodCall('refreshCases', { caseFilters: { handler: 'ann' }, activePolicyPack: {} })).resolves.toBeUndefined()
		expect(mockStore.fetchCases).toHaveBeenLastCalledWith({ handler: 'ann' })
	})
})
