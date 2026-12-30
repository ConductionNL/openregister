/*!
 * The register and schema slugs an object type is registered with, so a live
 * collection subscription does not read the register and schema again
 * (object-page-shares-its-context-reads).
 *
 * @spec openspec/changes/archive/2026-12-11-object-page-shares-its-context-reads/tasks.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */

import { ensureTypeWithSlugs, slugsOfPair } from './objectTypeSlugs.js'

/**
 * A package object store stand-in with a type registry.
 *
 * @param {object} registry The registered types
 * @return {object} The store
 */
function store(registry = {}) {
	const s = {
		objectTypeRegistry: registry,
		get objectTypes() {
			return Object.keys(this.objectTypeRegistry)
		},
		registerObjectType: jest.fn((type, schema, register, slugs = {}) => {
			s.objectTypeRegistry[type] = {
				schema,
				register,
				registerSlug: slugs.registerSlug ?? null,
				schemaSlug: slugs.schemaSlug ?? null,
			}
		}),
	}
	return s
}

const REGISTER = { id: 25, slug: 'vocabulary' }
const SCHEMA = { id: 38, slug: 'conceptScheme' }

describe('slugsOfPair', () => {
	it('gives the slugs of the items that are the pair, ids compared as text', () => {
		expect(
			slugsOfPair(
				{ register: REGISTER, schema: SCHEMA },
				{ register: '25', schema: '38' },
			),
		).toEqual({ registerSlug: 'vocabulary', schemaSlug: 'conceptScheme' })
	})

	it('leaves out an item that is another register or schema, or has no slug', () => {
		expect(
			slugsOfPair(
				{ register: REGISTER, schema: SCHEMA },
				{ register: 26, schema: 38 },
			),
		).toEqual({ schemaSlug: 'conceptScheme' })
		expect(
			slugsOfPair(
				{ register: { id: 25 }, schema: null },
				{ register: 25, schema: 38 },
			),
		).toEqual({})
		expect(
			slugsOfPair(
				{ register: null, schema: undefined },
				{ register: 25, schema: 38 },
			),
		).toEqual({})
		expect(slugsOfPair(null, { register: 25, schema: 38 })).toEqual({})
	})

	it('keeps the register slug before the schema slug', () => {
		expect(
			Object.keys(
				slugsOfPair(
					{ schema: SCHEMA, register: REGISTER },
					{ schema: 38, register: 25 },
				),
			),
		).toEqual(['registerSlug', 'schemaSlug'])
	})
})

describe('ensureTypeWithSlugs', () => {
	it('registers an unknown type with the slugs known', () => {
		const s = store()
		ensureTypeWithSlugs(s, {
			type: '25-38',
			schema: 38,
			register: 25,
			slugs: { registerSlug: 'vocabulary', schemaSlug: 'conceptScheme' },
		})

		expect(s.registerObjectType).toHaveBeenCalledWith('25-38', 38, 25, {
			registerSlug: 'vocabulary',
			schemaSlug: 'conceptScheme',
		})
	})

	it('registers an unknown type without slugs when none are known', () => {
		const s = store()
		ensureTypeWithSlugs(s, {
			type: '25-38',
			schema: 38,
			register: 25,
			slugs: {},
		})

		expect(s.registerObjectType).toHaveBeenCalledWith('25-38', 38, 25, {})
	})

	it('adds the slugs to a type registered without them, keeping its other fields', () => {
		const s = store({
			'25-38': {
				schema: '38',
				register: '25',
				registerSlug: null,
				schemaSlug: null,
				collectionUrl: '/x',
			},
		})
		ensureTypeWithSlugs(s, {
			type: '25-38',
			schema: '38',
			register: '25',
			slugs: { registerSlug: 'vocabulary', schemaSlug: 'conceptScheme' },
		})

		expect(s.registerObjectType).not.toHaveBeenCalled()
		expect(s.objectTypeRegistry['25-38']).toEqual({
			schema: '38',
			register: '25',
			registerSlug: 'vocabulary',
			schemaSlug: 'conceptScheme',
			collectionUrl: '/x',
		})
	})

	it('keeps slugs a type already has and fills only the missing one', () => {
		const config = {
			schema: 38,
			register: 25,
			registerSlug: 'kept',
			schemaSlug: null,
		}
		const s = store({ '25-38': config })
		ensureTypeWithSlugs(s, {
			type: '25-38',
			schema: 38,
			register: 25,
			slugs: { registerSlug: 'vocabulary', schemaSlug: 'conceptScheme' },
		})

		expect(s.objectTypeRegistry['25-38']).toEqual({
			schema: 38,
			register: 25,
			registerSlug: 'kept',
			schemaSlug: 'conceptScheme',
		})
	})

	it('leaves a complete type as it is (no reactive write)', () => {
		const config = {
			schema: 38,
			register: 25,
			registerSlug: 'a',
			schemaSlug: 'b',
		}
		const s = store({ '25-38': config })
		ensureTypeWithSlugs(s, {
			type: '25-38',
			schema: 38,
			register: 25,
			slugs: { registerSlug: 'vocabulary', schemaSlug: 'conceptScheme' },
		})

		expect(s.objectTypeRegistry['25-38']).toBe(config)
	})

	it('leaves a type the store lists without a registry entry alone', () => {
		const s = { objectTypes: ['25-38'], registerObjectType: jest.fn() }
		ensureTypeWithSlugs(s, {
			type: '25-38',
			schema: 38,
			register: 25,
			slugs: { registerSlug: 'vocabulary' },
		})

		expect(s.registerObjectType).not.toHaveBeenCalled()
	})
})
