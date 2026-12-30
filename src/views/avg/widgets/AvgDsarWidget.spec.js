/*!
 * AvgDsarWidget: the DSAR tab of the declared AVG page (story openregister#21926).
 *
 * Exercises the options object against a synthetic `this`, with the AVG store
 * mocked, as the AvgIndex specs do.
 *
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import AvgDsarWidget from './AvgDsarWidget.vue'
import { saveJson } from '../../../services/saveFile.js'
import { avgStore as mockStore } from '../../../store/store.js'

jest.mock('../../../store/store.js', () => ({
	__esModule: true,
	avgStore: {},
}))
jest.mock('../../../services/saveFile.js', () => ({
	__esModule: true,
	saveJson: jest.fn(),
}))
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
jest.mock('vue-material-design-icons/Download.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))
jest.mock('vue-material-design-icons/EyeOutline.vue', () => ({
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
jest.mock('vue-material-design-icons/TrashCanOutline.vue', () => ({
	__esModule: true,
	default: { name: 'icon', render: () => null },
}))

const { methods, computed } = AvgDsarWidget

/**
 * A synthetic `this` with the widget's methods bound to it.
 *
 * @param {object} dsar The form values
 * @return {object} The context
 */
function ctx(dsar) {
	const self = { dsar: { ...dsar }, dsarSummary: mockStore.getDsarSummary }
	for (const [name, fn] of Object.entries(methods)) {
		self[name] = fn.bind(self)
	}
	return self
}

describe('AvgDsarWidget', () => {
	beforeEach(() => {
		mockStore.runAccess = jest.fn().mockResolvedValue(undefined)
		mockStore.runErasure = jest.fn().mockResolvedValue(undefined)
		mockStore.runPortability = jest.fn().mockResolvedValue({ objects: [] })
		mockStore.getDsarSummary = { matchedCount: 3 }
		mockStore.getDsarResults = { count: 0, results: [] }
		mockStore.isLoading = false
		saveJson.mockClear()
	})

	it('starts with an empty subject and type', () => {
		expect(AvgDsarWidget.data()).toEqual({ dsar: { subject: '', type: '' } })
	})

	it('reads results, summary and loading from the store', () => {
		expect(computed.dsarResults()).toEqual({ count: 0, results: [] })
		expect(computed.dsarSummary()).toEqual({ matchedCount: 3 })
		expect(computed.loading()).toBe(false)
	})

	it('leaves an empty type out of the subject query', () => {
		expect(ctx({ subject: 'a@b.nl', type: '' }).subjectQuery()).toEqual({ subject: 'a@b.nl', type: undefined })
		expect(ctx({ subject: 'a@b.nl', type: 'email' }).subjectQuery()).toEqual({ subject: 'a@b.nl', type: 'email' })
	})

	it('runs an access request for the subject', async () => {
		await ctx({ subject: 'a@b.nl', type: 'email' }).runAccess()
		expect(mockStore.runAccess).toHaveBeenCalledWith({ subject: 'a@b.nl', type: 'email' })
	})

	it('previews an erasure as a dry run', async () => {
		await ctx({ subject: 'a@b.nl', type: '' }).runErasureDryRun()
		expect(mockStore.runErasure).toHaveBeenCalledWith({ subject: 'a@b.nl', type: undefined, dryRun: true })
	})

	it('erases only after the user confirms', async () => {
		global.confirm = jest.fn().mockReturnValue(false)
		await ctx({ subject: 'a@b.nl', type: '' }).confirmErasure()
		expect(mockStore.runErasure).not.toHaveBeenCalled()

		global.confirm = jest.fn().mockReturnValue(true)
		await ctx({ subject: 'a@b.nl', type: '' }).confirmErasure()
		expect(global.confirm).toHaveBeenCalledWith(expect.stringContaining('this subject'))
		expect(mockStore.runErasure).toHaveBeenCalledWith({ subject: 'a@b.nl', type: undefined, dryRun: false })
	})

	it('downloads the portability export under a file name made from the subject', async () => {
		await ctx({ subject: 'a@b.nl', type: '' }).downloadPortability()
		expect(saveJson).toHaveBeenCalledWith({ objects: [] }, 'avg-portability-a-b-nl.json')

		mockStore.runPortability = jest.fn().mockResolvedValue(null)
		saveJson.mockClear()
		await ctx({ subject: 'x', type: '' }).downloadPortability()
		expect(saveJson).not.toHaveBeenCalled()
	})
})
