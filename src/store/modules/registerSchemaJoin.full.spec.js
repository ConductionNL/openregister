/**
 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-schema-list-can-be-read-as-a-summary-without-property-definitions
 */
import { isSummaryRows, withFullSchemas } from './registerSchemaJoin.js'

describe('isSummaryRows', () => {
	it('tells summary rows (no properties) from full rows', () => {
		expect(isSummaryRows([{ id: 1, properties: {} }])).toBe(false)
		expect(isSummaryRows([{ id: 1, properties: {} }, { id: 2 }])).toBe(true)
		expect(isSummaryRows([])).toBe(false)
		expect(isSummaryRows(null)).toBe(false)
	})
})

describe('withFullSchemas', () => {
	const full = [{ id: 1, title: 'Zaak', properties: { a: {} }, '@self': { x: 1 } }]

	it('swaps a joined schema for the full one and keeps its object total', () => {
		const register = { id: 9, schemas: [{ id: 1, title: 'Zaak', stats: { objects: { total: 3 } } }, 'u-orphan'] }
		const [out] = withFullSchemas([register], full)
		expect(out.schemas[0]).toEqual({ id: 1, title: 'Zaak', properties: { a: {} }, stats: { objects: { total: 3 } } })
		expect(out.schemas[1]).toBe('u-orphan')
		expect(register.schemas[0].properties).toBeUndefined()
	})

	it('returns registers without a matching schema unchanged', () => {
		const untouched = { id: 8, schemas: [{ id: 5 }] }
		const noSchemas = { id: 7 }
		const registers = [untouched, noSchemas]
		const out = withFullSchemas(registers, full)
		expect(out[0]).toBe(untouched)
		expect(out[1]).toBe(noSchemas)
		expect(withFullSchemas(registers, [])).toBe(registers)
		expect(withFullSchemas(null, full)).toBeNull()
	})
})
