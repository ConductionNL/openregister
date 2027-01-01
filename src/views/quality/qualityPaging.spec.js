import { qualityStore } from '../../store/store.js'
/**
 * The quality pagers ask the store for the next and previous page with the
 * same `({ register, schema }, { limit, offset })` call the first page uses,
 * so page two of a low-quality or duplicates list reads the selected pair
 * instead of an empty selection.
 *
 * @spec openspec/specs/mdm-quality-api/spec.md#scenario-pagination
 * @spec openspec/specs/mdm-quality-api/spec.md#scenario-pagination-over-candidate-pairs
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import { qualityPaging } from './qualityPaging.js'

jest.mock('../../store/store.js', () => ({
	__esModule: true,
	qualityStore: {
		selectedRegister: 7,
		selectedSchema: 41,
		fetchLowQualityObjects: jest.fn(),
		fetchDuplicates: jest.fn(),
	},
}))

/**
 * A component instance stand-in: the mixin's methods bound to paging state.
 *
 * @param {string} action The store action the pager calls.
 * @param {string} prefix The state prefix the pager reads.
 * @param {number} offset The current offset.
 * @return {object} The bound methods.
 */
function pager(action, prefix, offset) {
	const vm = { [`${prefix}Limit`]: 20, [`${prefix}Offset`]: offset }
	const { methods } = qualityPaging(action, prefix)
	for (const [name, fn] of Object.entries(methods)) {
		vm[name] = fn.bind(vm)
	}
	return vm
}

describe('qualityPaging', () => {
	beforeEach(() => jest.clearAllMocks())

	it('asks for the next page of the selected register and schema', async () => {
		await pager('fetchLowQualityObjects', 'lowQuality', 0).nextPage()
		expect(qualityStore.fetchLowQualityObjects).toHaveBeenCalledWith(
			{ register: 7, schema: 41 },
			{ limit: 20, offset: 20 },
		)
	})

	it('asks for the previous page and never below zero', async () => {
		await pager('fetchDuplicates', 'duplicates', 20).previousPage()
		expect(qualityStore.fetchDuplicates).toHaveBeenCalledWith(
			{ register: 7, schema: 41 },
			{ limit: 20, offset: 0 },
		)
		await pager('fetchDuplicates', 'duplicates', 5).previousPage()
		expect(qualityStore.fetchDuplicates).toHaveBeenLastCalledWith(
			{ register: 7, schema: 41 },
			{ limit: 20, offset: 0 },
		)
	})
})
