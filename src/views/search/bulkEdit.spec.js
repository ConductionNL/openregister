/**
 * The Tables page's bulk edit (tables-bulk-jobs-and-file-search task 2.1):
 * which properties "Change a field" offers, the list query "Select all N
 * matching" hands over, and that the page passes both to CnIndexPage.
 *
 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md
 */
import fs from 'fs'
import path from 'path'
import {
	bulkEditConfig,
	bulkEditFields,
	bulkJobsHref,
	bulkListQuery,
} from './bulkEdit.js'

const schema = {
	properties: {
		notes: { type: 'string', order: 4 },
		title: { type: 'string', order: 1 },
		prioriteit: { type: 'string', enum: ['laag', 'hoog'], order: 2 },
		amount: { type: 'number', order: 3 },
		active: { type: ['boolean', 'null'] },
		id: { type: 'string', format: 'uuid' },
		contact: { type: 'string', format: 'email' },
		created: { type: 'string', readOnly: true },
		secret: { type: 'string', hideOnForm: true },
		tags: { type: 'array', items: { type: 'string' } },
		address: { type: 'object' },
		owner: { type: 'string', $ref: 'person' },
	},
}

describe('bulkEditFields', () => {
	it('offers the plain, writable values in form order and nothing per row', () => {
		expect(bulkEditFields(schema)).toEqual([
			'title',
			'prioriteit',
			'amount',
			'notes',
			'active',
		])
	})

	it('offers nothing for a schema without properties', () => {
		expect(bulkEditFields(null)).toEqual([])
		expect(bulkEditFields({})).toEqual([])
	})
})

describe('bulkEditConfig', () => {
	it('is the fields once one register and schema are listed', () => {
		expect(bulkEditConfig(schema, true)).toEqual({
			fields: ['title', 'prioriteit', 'amount', 'notes', 'active'],
		})
	})

	it('is off before a schema is chosen, or when nothing can be set', () => {
		expect(bulkEditConfig(schema, false)).toBeNull()
		expect(
			bulkEditConfig({ properties: { tags: { type: 'array' } } }, true),
		).toBeNull()
	})
})

describe('bulkListQuery', () => {
	it('is the search with empty values dropped, without register and schema', () => {
		expect(
			bulkListQuery({
				register: 5,
				schema: 12,
				_search: 'appel',
				_order: { title: 'asc' },
				_watching: null,
				_page: 3,
			}),
		).toEqual({ _search: 'appel', _order: { title: 'asc' }, _page: 3 })
	})

	it('flattens the filters into one key per field, as the search store sends them', () => {
		expect(
			bulkListQuery({
				register: 5,
				schema: 12,
				filters: { prioriteit: ['hoog'], status: [], kleur: 'rood' },
			}),
		).toEqual({ prioriteit: ['hoog'], kleur: 'rood' })
		expect(bulkListQuery({ register: 5, schema: 12, filters: [] })).toEqual({})
	})

	it('is null until a register and a schema are chosen', () => {
		expect(bulkListQuery({ register: 5, schema: null })).toBeNull()
		expect(bulkListQuery(null)).toBeNull()
	})
})

describe('bulkJobsHref', () => {
	it('is the Operations page the router knows', () => {
		const router = {
			resolve: jest.fn(() => ({
				matched: [{}],
				href: '/index.php/apps/openregister/operations',
			})),
		}
		expect(bulkJobsHref(router)).toBe('/index.php/apps/openregister/operations')
		expect(router.resolve).toHaveBeenCalledWith({ name: 'operationsConsole' })
	})

	it('is empty when the router has no such page, refuses the name, or is absent', () => {
		expect(
			bulkJobsHref({ resolve: () => ({ matched: [], href: '/operations' }) }),
		).toBe('')
		expect(
			bulkJobsHref({
				resolve: () => {
					throw new Error('No match')
				},
			}),
		).toBe('')
		expect(bulkJobsHref(null)).toBe('')
	})
})

describe('SearchIndex passes the bulk edit to CnIndexPage', () => {
	const source = fs.readFileSync(path.join(__dirname, 'SearchIndex.vue'), 'utf8')
	const indexPage = source.slice(
		source.indexOf('<CnIndexPage'),
		source.indexOf('>', source.indexOf('@quickFilterChange')),
	)

	it('turns on Change a field, Run a step and Select all matching', () => {
		expect(indexPage).toContain(':bulkEdit="bulkEdit"')
		expect(indexPage).toContain(
			':bulkTransitions="hasSelectedRegisters && hasSelectedSchemas"',
		)
		expect(indexPage).toContain(':listQuery="bulkQuery"')
	})

	it('links a job left running to the Operations page (D-3)', () => {
		expect(indexPage).toContain(':jobsHref="jobsHref"')
	})
})
