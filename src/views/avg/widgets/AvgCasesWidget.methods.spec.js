/*!
 * AvgCasesWidget, the Cases tab of the declared AVG page (story
 * openregister#21926): the case-list filters, the case detail's panels,
 * labels and deadline texts, evidence, escalation and the export bundle.
 *
 * Moved with the case logic from AvgIndex.methods.spec.js and the bundle cases
 * of AvgIndex.subjectRights.golden.spec.js, which left with AvgIndex. Like the
 * other AVG specs it exercises the options object against a synthetic `this`,
 * with the AVG store mocked.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

// Mock the store singleton the component imports so we can assert dispatches.
// The object is created inside the (hoisted) factory to avoid a TDZ, then
// referenced in the tests via the mocked module export.
import AvgCasesWidget from './AvgCasesWidget.vue'
import { saveBlob } from '../../../services/saveFile.js'
import { avgStore as mockStore } from '../../../store/store.js'

jest.mock('../../../services/saveFile.js', () => ({
	__esModule: true,
	saveBlob: jest.fn(),
}))
jest.mock('../../../store/store.js', () => ({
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
jest.mock('vue-material-design-icons/AccountCheckOutline.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/AccountSearch.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/AlertCircleOutline.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/AlertOutline.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/Archive.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/ArrowLeft.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/BankOutline.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/CheckCircleOutline.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/CheckboxMarkedCircleOutline.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/ClipboardTextClockOutline.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/ClockOutline.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/DatabaseSearchOutline.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/Download.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/EyeOutline.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/FileDocumentEditOutline.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/FileDocumentOutline.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/Magnify.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/MagnifyClose.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/Marker.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/OpenInNew.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/Pencil.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/Plus.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/Refresh.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/ShieldAlertOutline.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/ShieldLockOutline.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/TrashCanOutline.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))

const computedCall = (key, ctx) => AvgCasesWidget.computed[key].call(ctx)
const methodCall = (key, ctx, ...args) => AvgCasesWidget.methods[key].call(ctx, ...args)

describe('AvgCasesWidget — store-backed computed values', () => {
	beforeEach(() => {
		Object.assign(mockStore, { isLoading: true, getError: 'Boom' })
	})

	it('reads loading and error from the store', () => {
		expect(computedCall('loading', {})).toBe(true)
		expect(computedCall('error', {})).toBe('Boom')
	})

	it('offers every status after an "All statuses" option, labelled through statusLabel', () => {
		const ctx = { statusLabel: (s) => `label:${s}` }
		const options = computedCall('statusFilterOptions', ctx)

		expect(options[0]).toEqual({ value: null, label: 'All statuses' })
		expect(options.length).toBeGreaterThan(1)
		expect(options.slice(1).every((o) => o.label === `label:${o.value}`)).toBe(
			true,
		)
	})

	it('offers each distinct handler once after an "All handlers" option', () => {
		const ctx = {
			cases: [
				{ handler: 'ann' },
				{ handler: 'bob' },
				{ handler: 'ann' },
				{ handler: '' },
				{},
			],
		}

		expect(computedCall('handlerFilterOptions', ctx)).toEqual([
			{ value: null, label: 'All handlers' },
			{ value: 'ann', label: 'ann' },
			{ value: 'bob', label: 'bob' },
		])
	})

	it('shows finalise only when a finaliseDenial transition is available', () => {
		expect(
			computedCall('finaliseVisible', {
				availableTransitions: [
					{ action: 'assign' },
					{ action: 'finaliseDenial' },
				],
			}),
		).toBe(true)
		expect(
			computedCall('finaliseVisible', {
				availableTransitions: [{ action: 'assign' }],
			}),
		).toBe(false)
	})

	it('gives the case evidence and redactions only when they are lists', () => {
		const selectedCase = {
			evidence: [{ type: 'log' }],
			redactions: [{ field: 'name' }],
		}
		expect(computedCall('caseEvidence', { selectedCase })).toEqual([
			{ type: 'log' },
		])
		expect(computedCall('caseRedactions', { selectedCase })).toEqual([
			{ field: 'name' },
		])
		expect(
			computedCall('caseEvidence', { selectedCase: { evidence: 'x' } }),
		).toEqual([])
		expect(computedCall('caseRedactions', { selectedCase: null })).toEqual([])
	})
})

describe('AvgCasesWidget — case list and case detail', () => {
	beforeEach(() => {
		Object.assign(mockStore, {
			getActiveCase: null,
			fetchCases: jest.fn().mockResolvedValue([]),
			fetchActivePolicyPack: jest.fn().mockResolvedValue(null),
			fetchCase: jest.fn().mockResolvedValue(null),
			updateCase: jest.fn().mockResolvedValue(null),
			collectEvidence: jest.fn().mockResolvedValue({}),
			escalateRegulator: jest
				.fn()
				.mockResolvedValue({ status: 'sent', reference: 'AP-1' }),
		})
	})

	it('refreshes the cases with the filters set, and fetches the policy pack once', async () => {
		await methodCall('refreshCases', {
			caseFilters: { status: 'received', handler: 'ann', overdue: true },
			activePolicyPack: null,
		})
		await methodCall('refreshCases', {
			caseFilters: { status: null, handler: null, overdue: false },
			activePolicyPack: { pack: 1 },
		})

		expect(mockStore.fetchCases.mock.calls).toEqual([
			[{ status: 'received', handler: 'ann', isOverdue: 'true' }],
			[{}],
		])
		expect(mockStore.fetchActivePolicyPack).toHaveBeenCalledTimes(1)
	})

	it('swallows a failed case refresh', async () => {
		mockStore.fetchCases.mockRejectedValue(new Error('down'))

		await expect(
			methodCall('refreshCases', { caseFilters: {}, activePolicyPack: {} }),
		).resolves.toBeUndefined()
	})

	it("selects a case: resets the panels, loads it, then its jurisdiction's pack", async () => {
		const ctx = {
			selectedCaseId: null,
			identityResult: { status: 'ok' },
			escalateResult: { status: 'sent' },
			regulatorReferenceDraft: 'draft',
			selectedCase: { jurisdiction: 'NL' },
			caseId: (c) => methodCall('caseId', {}, c),
		}

		await methodCall('selectCase', ctx, { '@self': { id: 'c9' } })

		expect(ctx.selectedCaseId).toBe('c9')
		expect(ctx.identityResult).toBeNull()
		expect(ctx.escalateResult).toBeNull()
		expect(ctx.regulatorReferenceDraft).toBe('')
		expect(mockStore.fetchCase).toHaveBeenCalledWith('c9')
		expect(mockStore.fetchActivePolicyPack).toHaveBeenCalledWith({
			jurisdiction: 'NL',
		})
	})

	it('goes back to the list and clears the case panels', () => {
		const ctx = { selectedCaseId: 'c1', identityResult: {}, escalateResult: {} }

		methodCall('backToList', ctx)

		expect(ctx).toEqual({
			selectedCaseId: null,
			identityResult: null,
			escalateResult: null,
		})
	})

	it('labels a transition from its camel-cased action', () => {
		expect(methodCall('transitionLabel', {}, 'finaliseDenial')).toBe(
			'Finalise Denial',
		)
		expect(methodCall('transitionLabel', {}, 'assign')).toBe('Assign')
	})

	it('gives a tier its class, on-track when there is none', () => {
		expect(methodCall('tierClass', {}, 'breached')).toBe('tier tier-breached')
		expect(methodCall('tierClass', {}, null)).toBe('tier tier-on-track')
	})

	it('describes the deadline: overdue, days left, or unknown', () => {
		expect(
			methodCall('deadlineText', {}, { isOverdue: true, daysRemaining: 3 }),
		).toBe('Overdue')
		expect(
			methodCall('deadlineText', {}, { isOverdue: false, daysRemaining: 3 }),
		).toBe('3 day(s) left')
		expect(methodCall('deadlineText', {}, { isOverdue: false })).toBe('—')
	})

	it('describes the days remaining, counting overdue days as positive', () => {
		expect(methodCall('daysRemainingText', {}, {})).toBe('—')
		expect(methodCall('daysRemainingText', {}, { daysRemaining: -4 })).toBe(
			'Overdue by 4 day(s)',
		)
		expect(
			methodCall(
				'daysRemainingText',
				{},
				{ isOverdue: true, daysRemaining: 0 },
			),
		).toBe('Overdue by 0 day(s)')
		expect(methodCall('daysRemainingText', {}, { daysRemaining: 12 })).toBe(
			'12 day(s) remaining',
		)
	})

	it('records a regulator reference, clears the draft and reloads the case', async () => {
		const ctx = {
			selectedCaseId: 'c1',
			regulatorReferenceDraft: 'AP-2026-1',
			reloadSelectedCase: jest.fn().mockResolvedValue(),
		}

		await methodCall('recordRegulatorReference', ctx)

		expect(mockStore.updateCase).toHaveBeenCalledWith('c1', {
			regulatorReference: 'AP-2026-1',
		})
		expect(ctx.regulatorReferenceDraft).toBe('')
		expect(ctx.reloadSelectedCase).toHaveBeenCalledTimes(1)
	})

	it('records nothing without a draft, and keeps the draft when the update fails', async () => {
		const empty = {
			selectedCaseId: 'c1',
			regulatorReferenceDraft: '',
			reloadSelectedCase: jest.fn(),
		}
		await methodCall('recordRegulatorReference', empty)
		expect(mockStore.updateCase).not.toHaveBeenCalled()

		mockStore.updateCase.mockRejectedValue(new Error('refused'))
		const failing = {
			selectedCaseId: 'c1',
			regulatorReferenceDraft: 'AP-1',
			reloadSelectedCase: jest.fn(),
		}
		await methodCall('recordRegulatorReference', failing)
		expect(failing.regulatorReferenceDraft).toBe('AP-1')
		expect(failing.reloadSelectedCase).not.toHaveBeenCalled()
	})

	it('closes both case dialogs after a mutation and reloads the case', async () => {
		const ctx = {
			denialDialogOpen: true,
			redactionDialogOpen: true,
			reloadSelectedCase: jest.fn().mockResolvedValue(),
		}

		await methodCall('onCaseMutated', ctx)

		expect(ctx.denialDialogOpen).toBe(false)
		expect(ctx.redactionDialogOpen).toBe(false)
		expect(ctx.reloadSelectedCase).toHaveBeenCalledTimes(1)
	})

	it('harvests evidence for the case and reloads it; a failure reloads nothing', async () => {
		const ctx = {
			selectedCaseId: 'c1',
			reloadSelectedCase: jest.fn().mockResolvedValue(),
		}
		await methodCall('harvestEvidence', ctx)
		expect(mockStore.collectEvidence).toHaveBeenCalledWith('c1')
		expect(ctx.reloadSelectedCase).toHaveBeenCalledTimes(1)

		mockStore.collectEvidence.mockRejectedValue(new Error('down'))
		await methodCall('harvestEvidence', ctx)
		expect(ctx.reloadSelectedCase).toHaveBeenCalledTimes(1)
	})

	it('escalates to the regulator and keeps the answer for the case panel', async () => {
		const ctx = {
			selectedCaseId: 'c1',
			escalateResult: null,
			reloadSelectedCase: jest.fn().mockResolvedValue(),
		}

		await methodCall('runEscalate', ctx)

		expect(mockStore.escalateRegulator).toHaveBeenCalledWith('c1')
		expect(ctx.escalateResult).toEqual({ status: 'sent', reference: 'AP-1' })
		expect(ctx.reloadSelectedCase).toHaveBeenCalledTimes(1)
	})

	it('keeps no escalation answer when the escalation fails', async () => {
		mockStore.escalateRegulator.mockRejectedValue(new Error('refused'))
		const ctx = {
			selectedCaseId: 'c1',
			escalateResult: null,
			reloadSelectedCase: jest.fn(),
		}

		await methodCall('runEscalate', ctx)

		expect(ctx.escalateResult).toBeNull()
		expect(ctx.reloadSelectedCase).not.toHaveBeenCalled()
	})
})

describe('AvgCasesWidget — the export bundle', () => {
	beforeEach(() => {
		saveBlob.mockClear()
		Object.assign(mockStore, {
			generateBundle: jest.fn().mockResolvedValue({ downloadToken: 'tok' }),
			downloadBundle: jest.fn().mockResolvedValue(new Blob(['%PDF'])),
		})
	})

	it('generates the bundle, saves it under the case id and reloads the case', async () => {
		const ctx = { selectedCaseId: 'c-9', reloadSelectedCase: jest.fn().mockResolvedValue() }

		await methodCall('generateAndDownloadBundle', ctx)

		expect(mockStore.generateBundle).toHaveBeenCalledWith('c-9')
		expect(mockStore.downloadBundle).toHaveBeenCalledWith('c-9', 'tok')
		expect(saveBlob).toHaveBeenCalledWith(expect.any(Blob), 'dsar-case-c-9.pdf')
		expect(ctx.reloadSelectedCase).toHaveBeenCalledTimes(1)
	})

	it('saves nothing without a token or a file, and swallows a refusal', async () => {
		const ctx = { selectedCaseId: 'c-9', reloadSelectedCase: jest.fn() }

		mockStore.generateBundle.mockResolvedValueOnce({})
		await methodCall('generateAndDownloadBundle', ctx)
		expect(mockStore.downloadBundle).not.toHaveBeenCalled()

		mockStore.downloadBundle.mockResolvedValueOnce(null)
		await methodCall('generateAndDownloadBundle', ctx)

		mockStore.generateBundle.mockRejectedValueOnce(new Error('refused'))
		await expect(methodCall('generateAndDownloadBundle', ctx)).resolves.toBeUndefined()

		expect(saveBlob).not.toHaveBeenCalled()
		expect(ctx.reloadSelectedCase).not.toHaveBeenCalled()
	})
})
