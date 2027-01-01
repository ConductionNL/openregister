/*!
 * The tables page's Migrate and Validate bulk actions hand the selection to
 * the object store and open OpenRegister's own modal for it.
 *
 * @spec openspec/specs/entity-management-modals/spec.md
 * @license EUPL-1.2
 * @copyright 2027 Conduction B.V.
 */

const mockSetModal = jest.fn()
const mockSetDialog = jest.fn()
const mockSetSelectedObjects = jest.fn()

jest.mock('../pinia.js', () => ({}))
jest.mock('../store/modules/navigation.js', () => ({
	useNavigationStore: () => ({ setModal: mockSetModal, setDialog: mockSetDialog }),
}))
jest.mock('../store/modules/object.js', () => ({
	useObjectStore: () => ({ setSelectedObjects: mockSetSelectedObjects }),
}))

import customComponents, { openBulkMigrate, openBulkValidate } from '../customComponents.js'

beforeEach(() => {
	mockSetModal.mockClear()
	mockSetDialog.mockClear()
	mockSetSelectedObjects.mockClear()
})

describe('openBulkMigrate', () => {
	it('stages the selection and opens the migration modal', () => {
		openBulkMigrate({ selectedIds: ['a', 'b'] })

		expect(mockSetSelectedObjects).toHaveBeenCalledWith(['a', 'b'])
		expect(mockSetModal).toHaveBeenCalledWith('migrationObject')
	})

	it('does nothing without a selection', () => {
		openBulkMigrate({ selectedIds: [] })

		expect(mockSetSelectedObjects).not.toHaveBeenCalled()
		expect(mockSetModal).not.toHaveBeenCalled()
	})
})

describe('openBulkValidate', () => {
	it('stages the selection and opens the mass-validate dialog', () => {
		openBulkValidate({ selectedIds: ['c'] })

		expect(mockSetSelectedObjects).toHaveBeenCalledWith(['c'])
		expect(mockSetDialog).toHaveBeenCalledWith('massValidateObjects')
	})

	it('does nothing without a selection', () => {
		openBulkValidate(undefined)

		expect(mockSetDialog).not.toHaveBeenCalled()
	})
})

it('registers both handlers by the names the manifest uses', () => {
	expect(customComponents.openBulkMigrate).toBe(openBulkMigrate)
	expect(customComponents.openBulkValidate).toBe(openBulkValidate)
})
