/*!
 * MdmMergeWizardModal opened from a row of the duplicates index: the row's
 * pair (`object`) sets the merge, `objectA` surviving and `objectB` merged
 * away, and a finished merge asks the index to read its pairs again.
 *
 * @spec openspec/specs/mdm-merge-ui/spec.md#scenario-merge-action-is-offered-per-candidate-pair
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { emit } from '@nextcloud/event-bus'
import { flushPromises, mount } from '@vue/test-utils'
import MdmMergeWizardModal from './MdmMergeWizardModal.vue'
import { qualityStore } from '../../store/store.js'

jest.mock('@nextcloud/event-bus', () => ({ __esModule: true, emit: jest.fn() }))
jest.mock('@nextcloud/l10n', () => ({
	__esModule: true,
	translate: (app, text) => text,
}))
jest.mock('@nextcloud/vue', () =>
	jest.requireActual('../../../tests/unit/support/ncGolden.js').ncLibrary(),
)
jest.mock('../../components/shared/BusyButton.vue', () => ({
	name: 'BusyButton',
	render: () => null,
}))
jest.mock('../../store/store.js', () => ({
	__esModule: true,
	qualityStore: {
		schemas: [],
		registers: [],
		previewMerge: jest.fn(),
		executeMerge: jest.fn(),
	},
}))

/**
 * Mount the wizard with the given props.
 *
 * @param {object} props The props.
 * @return {Promise<object>} The wrapper.
 */
async function openWith(props) {
	qualityStore.previewMerge.mockResolvedValue({ references: [] })
	const wrapper = mount(MdmMergeWizardModal, {
		props,
		global: { mocks: { t: (app, text) => text } },
	})
	await flushPromises()
	return wrapper
}

describe('MdmMergeWizardModal opened on a candidate pair', () => {
	beforeEach(() => {
		jest.clearAllMocks()
	})

	it('previews the pair with objectA surviving and objectB merged away', async () => {
		await openWith({ object: { objectA: 'a-1', objectB: 'b-2', score: 0.93 } })
		expect(qualityStore.previewMerge).toHaveBeenCalledWith('b-2', 'a-1')
	})

	it('lets explicit from and into win over the pair', async () => {
		await openWith({ from: 'x', into: 'y', object: { objectA: 'a-1', objectB: 'b-2' } })
		expect(qualityStore.previewMerge).toHaveBeenCalledWith('x', 'y')
	})

	it('merges the pair, then asks the page to read its rows again and closes', async () => {
		qualityStore.executeMerge.mockResolvedValue({ id: 'op-1' })
		const wrapper = await openWith({ object: { objectA: 'a-1', objectB: 'b-2' } })
		await wrapper.vm.executeMerge()
		expect(qualityStore.executeMerge).toHaveBeenCalledWith(expect.objectContaining({ from: 'b-2', into: 'a-1' }))
		expect(emit).toHaveBeenCalledWith('cn:page:refresh', {})
		expect(wrapper.emitted('merged')).toHaveLength(1)
		expect(wrapper.emitted('close')).toHaveLength(1)
	})
})
