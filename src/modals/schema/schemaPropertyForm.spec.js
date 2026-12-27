/**
 * The defaults and option lists of the schema property form.
 *
 * @spec exclude Test of client-side form defaults.
 * @license EUPL-1.2
 * @copyright 2026 Conduction B.V.
 */
import {
	emptyCodedConfig,
	emptyFacetConfig,
	emptyPropertyDefinition,
	FILE_MIME_TYPES,
	formatSelect,
	GEO_FORMATS,
	geoFormatOptions,
	hasFormatChoice,
	inversedBySelect,
	itemsTypeSelect,
	objectHandlingSelect,
	propertyTypeSelect,
	typeChangeResets,
} from './schemaPropertyForm.js'

describe('schemaPropertyForm', () => {
	it('builds a fresh property definition each time', () => {
		const first = emptyPropertyDefinition()
		const second = emptyPropertyDefinition()

		first.items.objectConfiguration.schema = 'changed'
		first.fileConfiguration.allowedMimeTypes.push('image/png')
		first.oneOf.push({})

		expect(second.items.objectConfiguration.schema).toBe('')
		expect(second.fileConfiguration.allowedMimeTypes).toEqual([])
		expect(second.oneOf).toEqual([])
		expect(first.objectConfiguration).not.toBe(first.items.objectConfiguration)
	})

	it('defaults a new property to a visible, facetable, optional string', () => {
		const property = emptyPropertyDefinition()

		expect(property.type).toBe('string')
		expect(property.visible).toBe(true)
		expect(property.facetable).toBe(true)
		expect(property.required).toBe(false)
		expect(property.objectConfiguration.handling).toBe('nested-object')
		expect(property.fileConfiguration.handling).toBe('ignore')
	})

	it('builds fresh coded and facet configs', () => {
		const coded = emptyCodedConfig()
		coded.scheme = 'x'
		const facet = emptyFacetConfig()
		facet.title = 'x'

		expect(emptyCodedConfig().scheme).toBe('')
		expect(emptyCodedConfig().store).toBe('uri')
		expect(emptyFacetConfig()).toEqual({
			aggregated: true,
			title: '',
			description: '',
			order: '',
		})
	})

	it('offers every type for a property but not array or oneOf for its items', () => {
		const types = propertyTypeSelect().options
		const itemTypes = itemsTypeSelect().options

		expect(types).toEqual(
			expect.arrayContaining(['string', 'array', 'oneOf', 'object']),
		)
		expect(itemTypes).not.toContain('array')
		expect(itemTypes).not.toContain('oneOf')
		expect(itemTypes).toEqual(
			types.filter((type) => type !== 'array' && type !== 'oneOf'),
		)
	})

	it('returns option lists the caller may change without touching the next one', () => {
		propertyTypeSelect().options.push('bogus')
		formatSelect().options.length = 0

		expect(propertyTypeSelect().options).not.toContain('bogus')
		expect(formatSelect().options.length).toBeGreaterThan(0)
		expect(formatSelect().options).toContain('color-hsla')
	})

	it('offers the five geometry formats for an object and the string formats otherwise', () => {
		expect(formatSelect('object').options.map((option) => option.id)).toEqual([
			'geo:point',
			'geo:linestring',
			'geo:polygon',
			'geo:multipolygon',
			'geo:geometry',
		])
		expect(formatSelect('string').options).toContain('date-time')
		expect(formatSelect('string').options).not.toContain('geo:point')
		expect(formatSelect().options).toEqual(formatSelect('string').options)
	})

	it('labels every geometry format through the translator and stores its id', () => {
		const select = formatSelect('object')

		expect(select.options).toEqual([
			{ id: 'geo:point', label: 'Point' },
			{ id: 'geo:linestring', label: 'Line' },
			{ id: 'geo:polygon', label: 'Polygon' },
			{ id: 'geo:multipolygon', label: 'Multipolygon' },
			{ id: 'geo:geometry', label: 'Any geometry' },
		])
		expect(select.options.map(select.reduce)).toEqual([...GEO_FORMATS])
		expect(formatSelect('string').reduce).toBeUndefined()
	})

	it('builds a fresh labelled option list each time', () => {
		geoFormatOptions()[0].label = 'changed'

		expect(geoFormatOptions()[0]).toEqual({ id: 'geo:point', label: 'Point' })
	})

	it('hands out a copy of the geometry formats', () => {
		formatSelect('object').options.length = 0

		expect(formatSelect('object').options).toHaveLength(5)
		expect(Object.isFrozen(GEO_FORMATS)).toBe(true)
	})

	it('offers a format choice for strings and objects only', () => {
		expect(hasFormatChoice('string')).toBe(true)
		expect(hasFormatChoice('object')).toBe(true)
		expect(hasFormatChoice('number')).toBe(false)
		expect(hasFormatChoice('array')).toBe(false)
		expect(hasFormatChoice(undefined)).toBe(false)
	})
})

describe('schemaPropertyForm object handling and relations', () => {
	it('offers the four object handlings, each with a label and a description', () => {
		const { handling } = objectHandlingSelect()
		expect(handling.options.map((option) => option.value)).toEqual([
			'nested-object',
			'nested-schema',
			'related-schema',
			'uri',
		])
		expect(handling.options[0]).toEqual({
			value: 'nested-object',
			label: 'Nested object',
			description: 'Store the data inside the parent object',
		})
		expect(handling.reduce({ value: 'uri' })).toBe('uri')
		expect(handling.getOptionLabel({ value: 'uri' })).toBe('uri')
		expect(handling.getOptionLabel({})).toBe('')
	})

	it('lists the MIME types a file property can allow, without changing them', () => {
		expect(FILE_MIME_TYPES).toContain('application/pdf')
		expect(FILE_MIME_TYPES).toHaveLength(16)
		expect(Object.isFrozen(FILE_MIME_TYPES)).toBe(true)
	})

	it('disables the inversedBy select until a schema with properties is chosen', () => {
		expect(inversedBySelect(null)).toEqual({
			inputLabel: 'Select Property',
			multiple: false,
			options: [],
			disabled: true,
		})
		expect(inversedBySelect({ title: 'No properties' }).disabled).toBe(true)
	})

	it("offers the related schema's properties by key, title and description", () => {
		const select = inversedBySelect({
			properties: {
				owner: { title: 'Owner', description: 'Who owns it' },
				code: {},
			},
		})
		expect(select.disabled).toBe(false)
		expect(select.options).toEqual([
			{ value: 'owner', label: 'Owner', title: 'Who owns it' },
			{ value: 'code', label: 'code', title: 'code' },
		])
	})
})

describe('schemaPropertyForm type change resets', () => {
	it('gives a boolean a false default and a former boolean an empty one', () => {
		expect(typeChangeResets('boolean', 'string').default).toBe(false)
		expect(typeChangeResets('string', 'boolean').default).toBe('')
		expect(typeChangeResets('string', 'number')).not.toHaveProperty('default')
	})

	it("starts an integer's numeric bounds at 0", () => {
		expect(typeChangeResets('integer', 'string')).toMatchObject({
			minimum: 0,
			maximum: 0,
			multipleOf: 0,
			exclusiveMin: 0,
			exclusiveMax: 0,
		})
		expect(typeChangeResets('number', 'string')).not.toHaveProperty('minimum')
	})

	it('starts the item counts at 0 for any type but array', () => {
		expect(typeChangeResets('string', 'array')).toMatchObject({
			minItems: 0,
			maxItems: 0,
		})
		expect(typeChangeResets('array', 'string')).toEqual({})
	})
})
