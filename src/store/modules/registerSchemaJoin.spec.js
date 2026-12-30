/**
 * The registers boot read keeps schema ids with their object totals; the register
 * store joins them with the schema list read in the same wave, and reads the
 * expanded list when the join cannot place every schema.
 *
 * @spec openspec/specs/register-service-extensions/spec.md#requirement-the-registers-boot-read-carries-schema-ids-with-their-object-totals
 */
import { createPinia, setActivePinia } from 'pinia'
import { useRegisterStore } from './register.js'
import { joinRegisterSchemas } from './registerSchemaJoin.js'

const BOOT =
	'/index.php/apps/openregister/api/v1/registers?_extend[]=@self.stats&_extend[]=@self.schemaStats'
const EXPANDED =
	'/index.php/apps/openregister/api/v1/registers?_extend[]=schemas&_extend[]=@self.stats'
const SCHEMAS = '/index.php/apps/openregister/api/v1/schemas'

const schemaList = [
	{
		id: 10,
		uuid: 'u-10',
		slug: 'case',
		title: 'Case',
		properties: { a: { type: 'string' } },
		'@self': { extendedBy: [] },
	},
	{
		id: 20,
		uuid: 'u-20',
		slug: 'task',
		title: 'Task',
		properties: {},
		'@self': { extendedBy: [] },
	},
]

const bootRegisters = [
	{
		id: 1,
		title: 'Cases',
		schemas: [20, 10],
		stats: { objects: { total: 7 } },
		schemaStats: {
			10: { objects: { total: 5 } },
			20: { objects: { total: 2 } },
		},
	},
	{
		id: 2,
		title: 'Empty',
		schemas: [],
		stats: { objects: { total: 0 } },
		schemaStats: {},
	},
]

const expandedRegisters = [
	{
		id: 1,
		title: 'Cases',
		schemas: [
			{
				id: 20,
				uuid: 'u-20',
				slug: 'task',
				title: 'Task',
				properties: {},
				stats: { objects: { total: 2 } },
			},
			{
				id: 10,
				uuid: 'u-10',
				slug: 'case',
				title: 'Case',
				properties: { a: { type: 'string' } },
				stats: { objects: { total: 5 } },
			},
		],
		stats: { objects: { total: 7 } },
	},
	{ id: 2, title: 'Empty', schemas: [], stats: { objects: { total: 0 } } },
]

describe('joinRegisterSchemas', () => {
	it("puts every schema back in place, in the register's order, as the expanded read sent it", () => {
		expect(joinRegisterSchemas(bootRegisters, schemaList)).toEqual(
			expandedRegisters,
		)
	})

	it('does not change the lists it is given', () => {
		const registers = JSON.parse(JSON.stringify(bootRegisters))
		const schemas = JSON.parse(JSON.stringify(schemaList))
		joinRegisterSchemas(registers, schemas)
		expect(registers).toEqual(bootRegisters)
		expect(schemas).toEqual(schemaList)
	})

	it('counts a schema without a total as 0', () => {
		const joined = joinRegisterSchemas([{ id: 3, schemas: [10] }], schemaList)
		expect(joined[0].schemas[0].stats).toEqual({ objects: { total: 0 } })
	})

	it('places a schema named by uuid or slug', () => {
		const joined = joinRegisterSchemas(
			[{ id: 3, schemas: ['u-20', 'case'], schemaStats: {} }],
			schemaList,
		)
		expect(joined[0].schemas.map((schema) => schema.id)).toEqual([20, 10])
	})

	it('gives up on a schema the list does not hold (hidden from the reader, or an orphan)', () => {
		expect(
			joinRegisterSchemas(
				[{ id: 3, schemas: [10, 999], schemaStats: {} }],
				schemaList,
			),
		).toBeNull()
	})

	it('gives up on an answer that is not a list', () => {
		expect(joinRegisterSchemas(undefined, schemaList)).toBeNull()
		expect(joinRegisterSchemas(bootRegisters, null)).toBeNull()
	})

	it('does not place a schema under an empty identifier', () => {
		const schemas = [{ id: 30, uuid: '', slug: null, title: 'Bare' }]
		expect(joinRegisterSchemas([{ id: 4, schemas: [''] }], schemas)).toBeNull()
		expect(
			joinRegisterSchemas([{ id: 4, schemas: ['30'] }], schemas)[0].schemas[0]
				.title,
		).toBe('Bare')
	})

	it('keeps a register without schemas, and gives up on the first register naming an unknown schema', () => {
		expect(joinRegisterSchemas([{ id: 5 }], schemaList)).toEqual([
			{ id: 5, schemas: [] },
		])
		expect(
			joinRegisterSchemas(
				[
					{ id: 5, schemas: [10] },
					{ id: 6, schemas: [99] },
				],
				schemaList,
			),
		).toBeNull()
		expect(joinRegisterSchemas(null, schemaList)).toBeNull()
	})
})

describe('refreshRegisterList', () => {
	let answers
	let requested

	/**
	 * @param {object} body The JSON body.
	 * @param {boolean} ok Whether the answer is a success.
	 * @return {object} A fetch response.
	 */
	function answer(body, ok = true) {
		return { ok, status: ok ? 200 : 500, json: async () => body }
	}

	beforeEach(() => {
		setActivePinia(createPinia())
		requested = []
		answers = {
			[BOOT]: () => answer({ results: bootRegisters }),
			[EXPANDED]: () => answer({ results: expandedRegisters }),
			[SCHEMAS]: () => answer({ results: schemaList }),
		}
		global.fetch = jest.fn(async (url) => {
			requested.push(url)
			return answers[url]()
		})
	})

	afterEach(() => {
		delete global.fetch
	})

	it('reads the ids-only list and the schema list once each, and stores the joined registers', async () => {
		const store = useRegisterStore()
		const { data } = await store.refreshRegisterList()
		expect(requested.sort()).toEqual([BOOT, SCHEMAS].sort())
		expect(data).toEqual(expandedRegisters)
		expect(
			store.registerList.map((register) =>
				register.schemas.map((schema) => schema.id),
			),
		).toEqual([[20, 10], []])
	})

	// @spec openspec/specs/register-service-extensions/spec.md#scenario-a-register-names-a-schema-the-readers-schema-list-does-not-hold
	it('reads the expanded list when a schema is not in the schema list', async () => {
		answers[SCHEMAS] = () => answer({ results: [schemaList[0]] })
		const { data } = await useRegisterStore().refreshRegisterList()
		expect(requested).toContain(EXPANDED)
		expect(data).toEqual(expandedRegisters)
	})

	it('reads the expanded list when the schema list fails', async () => {
		answers[SCHEMAS] = () => answer({ message: 'no' }, false)
		const { data } = await useRegisterStore().refreshRegisterList()
		expect(requested).toContain(EXPANDED)
		expect(data).toEqual(expandedRegisters)
	})

	it('reads the expanded list when the boot read fails', async () => {
		answers[BOOT] = () => answer({ message: 'no' }, false)
		const { data } = await useRegisterStore().refreshRegisterList()
		expect(requested).toContain(EXPANDED)
		expect(data).toEqual(expandedRegisters)
	})

	it('searches on the expanded list, as before', async () => {
		answers[EXPANDED + '&_search=case'] = () =>
			answer({ results: expandedRegisters })
		await useRegisterStore().refreshRegisterList('case')
		expect(requested).toEqual([EXPANDED + '&_search=case'])
	})
})
