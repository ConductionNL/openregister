import { objectStore, registerStore, schemaStore } from '../store/store.js'
/**
 * The live collection subscription registers its type with the register and
 * schema slugs the stores hold, also when another view registered the type
 * first without them, so nextcloud-vue's subscribe() does not read the
 * register and schema again (object-page-shares-its-context-reads).
 *
 * @spec openspec/changes/archive/2026-12-11-object-page-shares-its-context-reads/tasks.md
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import { liveCollectionMethods } from './liveCollectionSubscription.js'

jest.mock('../store/store.js', () => ({
	__esModule: true,
	objectStore: {},
	registerStore: {},
	schemaStore: {},
}))

const methods = liveCollectionMethods({
	tag: '[test]',
	currentType: (vm) => vm.type,
})

/**
 * Reset the stores: a package object store with a registry, and the register
 * and schema items.
 *
 * @param {object} registry The registered types
 * @param {object|null} register The register item
 * @param {object|null} schema The schema item
 * @return {void}
 */
function stores(registry, register, schema) {
	for (const store of [objectStore, registerStore, schemaStore]) {
		for (const key of Object.keys(store)) delete store[key]
	}
	Object.assign(objectStore, {
		objectTypeRegistry: registry,
		get objectTypes() {
			return Object.keys(this.objectTypeRegistry)
		},
		registerObjectType: jest.fn(),
	})
	registerStore.registerItem = register
	schemaStore.schemaItem = schema
}

describe('ensureLiveObjectType', () => {
	it('fills the slugs into a type the record page registered without them', () => {
		stores(
			{
				'25-38': {
					schema: '38',
					register: '25',
					registerSlug: null,
					schemaSlug: null,
				},
			},
			{ id: 25, slug: 'vocabulary' },
			{ id: 38, slug: 'conceptScheme' },
		)

		expect(methods.ensureLiveObjectType('25-38')).toBe(true)
		expect(objectStore.registerObjectType).not.toHaveBeenCalled()
		expect(objectStore.objectTypeRegistry['25-38']).toEqual({
			schema: '38',
			register: '25',
			registerSlug: 'vocabulary',
			schemaSlug: 'conceptScheme',
		})
	})

	it('adds no slugs of another register or schema to a known type', () => {
		const config = {
			schema: 38,
			register: 25,
			registerSlug: null,
			schemaSlug: null,
		}
		stores(
			{ '25-38': config },
			{ id: 7, slug: 'other' },
			{ id: 9, slug: 'elsewhere' },
		)

		expect(methods.ensureLiveObjectType('25-38')).toBe(true)
		expect(objectStore.objectTypeRegistry['25-38']).toBe(config)
	})

	it('registers an unknown type with the slugs of the items in scope', () => {
		stores({}, { id: 25, slug: 'vocabulary' }, { id: 38, slug: 'conceptScheme' })

		expect(methods.ensureLiveObjectType('25-38')).toBe(true)
		expect(objectStore.registerObjectType).toHaveBeenCalledWith(
			'25-38',
			38,
			25,
			{ registerSlug: 'vocabulary', schemaSlug: 'conceptScheme' },
		)
	})

	it('accepts a type the store lists without a registry entry', () => {
		stores({ '25-38': null }, null, null)

		expect(methods.ensureLiveObjectType('25-38')).toBe(true)
		expect(objectStore.registerObjectType).not.toHaveBeenCalled()
	})

	it('registers an unknown type with null slugs when the items have none', () => {
		stores({}, { id: 25 }, { id: 38 })

		expect(methods.ensureLiveObjectType('25-38')).toBe(true)
		expect(objectStore.registerObjectType).toHaveBeenCalledWith(
			'25-38',
			38,
			25,
			{ registerSlug: null, schemaSlug: null },
		)
	})

	it('registers nothing without a register and schema in scope', () => {
		stores({}, null, null)

		expect(methods.ensureLiveObjectType('25-38')).toBe(false)
		expect(objectStore.registerObjectType).not.toHaveBeenCalled()
	})
})
