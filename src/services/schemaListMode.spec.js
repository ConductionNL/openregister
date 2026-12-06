/**
 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-schema-list-can-be-read-as-a-summary-without-property-definitions
 */
import { nextTick, reactive } from 'vue'
import { followSchemaListMode, readsSummarySchemaList, SUMMARY_SCHEMA_LIST_PAGES } from './schemaListMode.js'

/**
 * A router stand-in: the current location resolves to `name`, guards are kept.
 *
 * @param {string|null} name The route name the current location resolves to.
 * @return {object} The router.
 */
function fakeRouter(name) {
	const guards = []
	return {
		guards,
		options: { history: { location: '/somewhere' } },
		resolve: jest.fn(() => ({ name })),
		beforeEach: jest.fn((guard) => {
			guards.push(guard)
			return () => guards.splice(guards.indexOf(guard), 1)
		}),
	}
}

/**
 * @return {object} A schema store stand-in.
 */
function fakeSchemaStore() {
	return { useSummarySchemaList: jest.fn(), needFullSchemaList: jest.fn() }
}

describe('readsSummarySchemaList', () => {
	it('is true for the summary pages only', () => {
		expect(SUMMARY_SCHEMA_LIST_PAGES).toEqual(['dashboard', 'deleted', 'audit-trails', 'search-trails'])
		expect(readsSummarySchemaList({ name: 'audit-trails' })).toBe(true)
		expect(readsSummarySchemaList({ name: 'schemas' })).toBe(false)
		expect(readsSummarySchemaList({ name: undefined })).toBe(false)
		expect(readsSummarySchemaList(null)).toBe(false)
	})
})

describe('followSchemaListMode', () => {
	it('leaves a page outside the summary set on the full list, with no guard', () => {
		const router = fakeRouter('schemas')
		const schemaStore = fakeSchemaStore()
		followSchemaListMode(router, { schemaStore, navigationStore: reactive({ modal: false, dialog: false }) })
		expect(schemaStore.useSummarySchemaList).not.toHaveBeenCalled()
		expect(router.beforeEach).not.toHaveBeenCalled()
	})

	it('leaves a location the router cannot resolve on the full list', () => {
		const router = fakeRouter('dashboard')
		router.resolve.mockImplementation(() => {
			throw new Error('no match')
		})
		const schemaStore = fakeSchemaStore()
		followSchemaListMode(router, { schemaStore, navigationStore: reactive({ modal: false, dialog: false }) })
		expect(schemaStore.useSummarySchemaList).not.toHaveBeenCalled()
	})

	it('boots a summary page on the summary and needs the full list on leaving the set, once', () => {
		const router = fakeRouter('audit-trails')
		const schemaStore = fakeSchemaStore()
		followSchemaListMode(router, { schemaStore, navigationStore: reactive({ modal: false, dialog: false }) })
		expect(router.resolve).toHaveBeenCalledWith('/somewhere')
		expect(schemaStore.useSummarySchemaList).toHaveBeenCalledTimes(1)

		router.guards[0]({ name: 'deleted' })
		expect(schemaStore.needFullSchemaList).not.toHaveBeenCalled()

		router.guards[0]({ name: 'registerDetail' })
		expect(schemaStore.needFullSchemaList).toHaveBeenCalledTimes(1)
		expect(router.guards).toHaveLength(0)
	})

	it.each(['modal', 'dialog'])('needs the full list when a %s opens on a summary page', async (kind) => {
		const router = fakeRouter('dashboard')
		const schemaStore = fakeSchemaStore()
		const navigationStore = reactive({ modal: false, dialog: false })
		followSchemaListMode(router, { schemaStore, navigationStore })

		navigationStore[kind] = 'viewObject'
		await nextTick()
		expect(schemaStore.needFullSchemaList).toHaveBeenCalledTimes(1)

		navigationStore[kind] = false
		await nextTick()
		navigationStore[kind] = 'other'
		await nextTick()
		expect(schemaStore.needFullSchemaList).toHaveBeenCalledTimes(1)
		expect(router.guards).toHaveLength(0)
	})
})
