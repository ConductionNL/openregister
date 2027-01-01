/*!
 * The tables page's row and bulk actions that open OpenRegister dialogs.
 *
 * @spec openspec/changes/declarative-pages-own-gap-2-tables/specs/openregister-app-manifest/spec.md
 * @license EUPL-1.2
 * @copyright 2027 Conduction B.V.
 */

jest.mock('../store/store.js', () => ({
	navigationStore: { setModal: jest.fn(), setDialog: jest.fn() },
	objectStore: { setObjectItem: jest.fn(), setSelectedObjects: jest.fn() },
}))

import handlers, {
	mergeObjectRow,
	migrateSelectedObjects,
	saveObjectRowAsTemplate,
	validateSelectedObjects,
} from './objectListActions.js'

const { navigationStore, objectStore } = jest.requireMock('../store/store.js')

beforeEach(() => jest.clearAllMocks())

describe('tables page object actions', () => {
	it('Merge makes the row active and opens the merge modal', async () => {
		const row = { id: 'a1', title: 'A' }
		await mergeObjectRow(row)
		expect(objectStore.setObjectItem).toHaveBeenCalledWith(row)
		expect(navigationStore.setModal).toHaveBeenCalledWith('mergeObject')
		expect(navigationStore.setDialog).not.toHaveBeenCalled()
	})

	it('Save as template makes the row active and opens the template dialog', async () => {
		const row = { id: 'a2' }
		await saveObjectRowAsTemplate(row)
		expect(objectStore.setObjectItem).toHaveBeenCalledWith(row)
		expect(navigationStore.setDialog).toHaveBeenCalledWith('saveRecordTemplate')
	})

	it('a row action without a row opens nothing', async () => {
		await mergeObjectRow(undefined)
		expect(objectStore.setObjectItem).not.toHaveBeenCalled()
		expect(navigationStore.setModal).not.toHaveBeenCalled()
	})

	it('Validate stages the selection and opens the mass-validate dialog', async () => {
		await validateSelectedObjects({ selectedIds: ['x', 7], count: 2 })
		expect(objectStore.setSelectedObjects).toHaveBeenCalledWith(['x', '7'])
		expect(navigationStore.setDialog).toHaveBeenCalledWith('massValidateObjects')
	})

	it('Migrate stages the selection and opens the migration modal', async () => {
		await migrateSelectedObjects({ selectedIds: ['y'] })
		expect(objectStore.setSelectedObjects).toHaveBeenCalledWith(['y'])
		expect(navigationStore.setModal).toHaveBeenCalledWith('migrationObject')
	})

	it('a bulk action with an empty selection opens nothing', async () => {
		await validateSelectedObjects({ selectedIds: [] })
		await migrateSelectedObjects(undefined)
		expect(objectStore.setSelectedObjects).not.toHaveBeenCalled()
		expect(navigationStore.setDialog).not.toHaveBeenCalled()
		expect(navigationStore.setModal).not.toHaveBeenCalled()
	})

	it('exports every handler by the name the manifest uses', () => {
		expect(Object.keys(handlers).sort()).toEqual([
			'mergeObjectRow',
			'migrateSelectedObjects',
			'saveObjectRowAsTemplate',
			'validateSelectedObjects',
		])
	})
})
