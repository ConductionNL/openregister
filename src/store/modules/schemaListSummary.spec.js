/**
 * The summary form of the boot schema list: which URL a list read asks, that a summary
 * read never lands over the full list, and that the registers joined with the summary
 * take the full schemas when they arrive.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-schema-list-can-be-read-as-a-summary-without-property-definitions
 */

const LIST = '/index.php/apps/openregister/api/v1/schemas'
const REGISTERS = '/index.php/apps/openregister/api/v1/registers?_extend[]=@self.stats&_extend[]=@self.schemaStats'

const fullRows = [
	{ id: 1, uuid: 'u1', slug: 'zaak', title: 'Zaak', properties: { naam: { type: 'string' } }, '@self': { extendedBy: [] } },
	{ id: 2, uuid: 'u2', slug: 'taak', title: 'Taak', properties: { titel: { type: 'string' } } },
]
const summaryRows = fullRows.map((row) => Object.fromEntries(Object.entries(row).filter(([key]) => key !== 'properties')))

/**
 * A fetch answering the schema list (full or summary) and the register boot read;
 * `hold` keeps a URL's answer until its release function is called.
 *
 * @param {Array<string>} calls The URLs asked, in order.
 * @param {object} hold Held answers by URL: the test sets `hold[url] = true`.
 * @return {Function} The fetch mock.
 */
function fakeFetch(calls, hold = {}) {
	return jest.fn((url) => {
		calls.push(url)
		let results
		if (url === LIST) {
			results = fullRows
		} else if (url === LIST + '?_view=summary') {
			results = summaryRows
		} else if (url === REGISTERS) {
			results = [{ id: 9, title: 'Zaken', schemas: [1, 2], schemaStats: { 1: { objects: { total: 4 } } } }]
		} else {
			results = []
		}
		const answer = { ok: true, json: async () => ({ results }) }
		if (hold[url] === true) {
			return new Promise((resolve) => {
				hold[url] = () => resolve(answer)
			})
		}
		return Promise.resolve(answer)
	})
}

describe('summary schema list', () => {
	let schemaModule
	let registerModule
	let calls

	beforeEach(async () => {
		jest.resetModules()
		schemaModule = await import('./schema.js')
		registerModule = await import('./register.js')
		const { createPinia, setActivePinia } = await import('pinia')
		setActivePinia(createPinia())
		calls = []
		global.fetch = fakeFetch(calls)
	})

	it('asks the summary, the full list or a search', () => {
		expect(schemaModule.schemaListUrl(null, true)).toBe(LIST + '?_view=summary')
		expect(schemaModule.schemaListUrl(null, false)).toBe(LIST)
		expect(schemaModule.schemaListUrl('', true)).toBe(LIST + '?_view=summary')
		expect(schemaModule.schemaListUrl('a b', true)).toBe(LIST + '?_search=a%20b')
	})

	it('reads the full list by default and keeps its rows', async () => {
		const store = schemaModule.useSchemaStore()
		await store.refreshSchemaList()
		expect(calls).toEqual([LIST])
		expect(store.schemaListHoldsSummary).toBe(false)
		expect(schemaModule.fullSchemaRows()).toEqual(fullRows)
	})

	it('reads the summary once set to, shared between callers in flight', async () => {
		const store = schemaModule.useSchemaStore()
		store.useSummarySchemaList()
		await Promise.all([store.refreshSchemaList(), store.refreshSchemaList()])
		expect(calls).toEqual([LIST + '?_view=summary'])
		expect(store.schemaListHoldsSummary).toBe(true)
		expect(store.schemaList.map((schema) => schema.title)).toEqual(['Zaak', 'Taak'])
		expect(schemaModule.fullSchemaRows()).toBeNull()
	})

	it('replaces the summary with the full list once, in the store and in the registers', async () => {
		const schemaStore = schemaModule.useSchemaStore()
		const registerStore = registerModule.useRegisterStore()
		schemaStore.useSummarySchemaList()
		await registerStore.refreshRegisterList()
		expect(registerStore.registerList[0].schemas[0].properties).toBeUndefined()

		await Promise.all([schemaStore.needFullSchemaList(), schemaStore.needFullSchemaList()])

		expect(calls.filter((url) => url === LIST)).toHaveLength(1)
		expect(schemaStore.schemaListHoldsSummary).toBe(false)
		expect(schemaStore.schemaList[0].properties).toEqual({ naam: { type: 'string' } })
		const [zaak, taak] = registerStore.registerList[0].schemas
		expect(zaak.properties).toEqual({ naam: { type: 'string' } })
		expect(zaak.stats).toEqual({ objects: { total: 4 } })
		expect(zaak['@self']).toBeUndefined()
		expect(taak.stats).toEqual({ objects: { total: 0 } })

		await schemaStore.refreshSchemaList()
		expect(calls.at(-1)).toBe(LIST)
	})

	it('answers a summary read still on its way with the full list once that is asked', async () => {
		const hold = { [LIST + '?_view=summary']: true }
		global.fetch = fakeFetch(calls, hold)
		const store = schemaModule.useSchemaStore()
		store.useSummarySchemaList()
		const boot = store.refreshSchemaList()

		await store.needFullSchemaList()
		hold[LIST + '?_view=summary']()
		const answer = await boot

		expect(answer.data).toEqual(fullRows)
		expect(store.schemaListHoldsSummary).toBe(false)
		expect(store.schemaList[0].properties).toEqual({ naam: { type: 'string' } })
	})

	it('gives registers joined with the summary the full schemas read before they arrived', async () => {
		const hold = { [REGISTERS]: true }
		global.fetch = fakeFetch(calls, hold)
		const schemaStore = schemaModule.useSchemaStore()
		const registerStore = registerModule.useRegisterStore()
		schemaStore.useSummarySchemaList()
		const registers = registerStore.refreshRegisterList()
		await schemaStore.refreshSchemaList()

		await schemaStore.needFullSchemaList()
		hold[REGISTERS]()
		await registers

		expect(registerStore.registerList[0].schemas[1].properties).toEqual({ titel: { type: 'string' } })
	})

	it('leaves the summary and the registers as they are when the full read fails', async () => {
		const schemaStore = schemaModule.useSchemaStore()
		schemaStore.useSummarySchemaList()
		await schemaStore.refreshSchemaList()
		global.fetch = jest.fn(() => Promise.reject(new Error('offline')))

		await schemaStore.needFullSchemaList()

		expect(schemaStore.schemaListHoldsSummary).toBe(true)
		expect(schemaStore.schemaListSummary).toBe(false)
	})
})
