/**
 * The branches of the bulk edit helpers the main spec leaves untested: every
 * reason a property is left out, every filter value that is kept or dropped,
 * and every router answer that yields no link.
 *
 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md
 */
import { bulkEditFields, bulkJobsHref, bulkListQuery } from './bulkEdit.js'

describe('bulkEditFields leaves out', () => {
	it.each([
		['an immutable value', { type: 'string', immutable: true }],
		['a relation', { type: 'string', relation: 'person' }],
		['an inverse relation', { type: 'string', inversedBy: 'owner' }],
		['a null-only type', { type: ['null'] }],
		['a type it cannot set', { type: 'object' }],
		['a property without a type', {}],
		['a file', { type: 'string', format: 'file' }],
		['a property that is not an object', 'string'],
		['a missing property', null],
	])('%s', (_label, property) => {
		expect(bulkEditFields({ properties: { field: property } })).toEqual([])
	})

	it('keeps a format it does not know, a non-string format and a false flag', () => {
		const properties = {
			a: { type: 'string', format: 'date' },
			b: { type: 'integer', format: 5 },
			c: {
				type: 'boolean',
				readOnly: false,
				hideOnForm: false,
				immutable: false,
			},
		}
		expect(bulkEditFields({ properties })).toEqual(['a', 'b', 'c'])
	})

	it('reads properties that are not an object as none', () => {
		expect(bulkEditFields({ properties: null })).toEqual([])
		expect(bulkEditFields({ properties: 'title' })).toEqual([])
	})

	it('orders numeric strings and keeps unordered ones last', () => {
		const properties = {
			z: { type: 'string' },
			b: { type: 'string', order: '2' },
			a: { type: 'string', order: 1 },
		}
		expect(bulkEditFields({ properties })).toEqual(['a', 'b', 'z'])
	})
})

describe('bulkListQuery keeps and drops', () => {
	it('is null when the register or schema is undefined', () => {
		expect(bulkListQuery({ schema: 12 })).toBeNull()
		expect(bulkListQuery({ register: 5 })).toBeNull()
		expect(bulkListQuery({ register: 0, schema: 0 })).toEqual({})
	})

	it('drops empty filter values but keeps a truthy one', () => {
		const filters = {
			zero: 0,
			empty: '',
			no: false,
			none: null,
			gone: undefined,
			one: 1,
			yes: true,
			obj: {},
		}
		expect(bulkListQuery({ register: 1, schema: 2, filters })).toEqual({
			one: 1,
			yes: true,
			obj: {},
		})
	})

	it('lets a filter replace a search param of the same name, in its place', () => {
		const query = bulkListQuery({
			register: 1,
			schema: 2,
			a: 'x',
			b: 'y',
			filters: { a: ['z'] },
		})
		expect(query).toEqual({ a: ['z'], b: 'y' })
		expect(Object.keys(query)).toEqual(['a', 'b'])
	})

	it('ignores filters that are not an object and keeps 0 and false search params', () => {
		expect(
			bulkListQuery({
				register: 1,
				schema: 2,
				filters: 'kleur',
				_page: 0,
				_flag: false,
				_q: '',
			}),
		).toEqual({ _page: 0, _flag: false })
	})

	it('does not change the params it was given', () => {
		const params = { register: 1, schema: 2, filters: { a: ['x'] } }
		bulkListQuery(params)
		expect(params).toEqual({ register: 1, schema: 2, filters: { a: ['x'] } })
	})
})

describe('bulkJobsHref has no link when', () => {
	it.each([
		['the router cannot resolve', { resolve: 'operations' }],
		['the router resolves nothing', { resolve: () => null }],
		['the route matches nothing', { resolve: () => ({ href: '/operations' }) }],
		['the route has no address', { resolve: () => ({ matched: [{}] }) }],
	])('%s', (_label, router) => {
		expect(bulkJobsHref(router)).toBe('')
	})
})
